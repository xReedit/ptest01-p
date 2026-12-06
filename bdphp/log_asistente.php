<?php
	// Asistente IA del POS: endpoint del chat. POST JSON, sobre {success, datos, error}.
	// Plan: docs/superpowers/plans/2026-11-30-asistente-ia-pos.md (Task 7)  -  Deploy: plan/ASISTENTE-IA-DEPLOY.md
	// op=estado    -> {activo, acciones: [nombre]}  (activo=false sin config, sede apagada o sin acciones permitidas; no llama a la IA)
	// op=mensaje   {idconversacion?, texto} -> {idconversacion, texto, opciones, vista_previa}
	// op=confirmar {idaccion, extra: {clave?}} -> {texto, refrescar}   (aqui se escribe; la IA nunca escribe)
	// op=cancelar  {idaccion} -> {texto: 'Cancelado.'}
	// idorg/idsede/idusuario/rol/acc salen de la sesion (asisSesion). AsisError -> su texto; otro error -> texto generico + error_log.
	// La clave de un usuario nuevo llega solo en extra.clave: no se guarda en asistente_accion ni en asistente_mensaje.
	// Sin funciones con nombre (solo closures): test/asistente.endpoint.test.php incluye este archivo varias veces en
	// el mismo proceso para simular peticiones seguidas sobre la misma transaccion de prueba.
	require_once __DIR__ . '/SecurityGuard.php';
	SecurityGuard::verificarAcceso();
	header('Content-Type: application/json;charset=utf-8');
	header('Cache-Control: no-cache');
	include "ManejoBD.php";
	require_once __DIR__ . '/asistente/_ia.php';
	date_default_timezone_set('America/Lima');

	// solo se lee la sesion: se suelta el candado antes de la IA (hasta 45 s por vuelta) y de confirmar
	$s = asisSesion();
	session_write_close();
	$bd = new xManejoBD("restobar");
	// asistente_* es utf8mb4: con utf8 (3 bytes) un emoji en el texto se cortaba. En tablas de negocio (latin1/utf8) un
	// caracter de 4 bytes queda como '?' (sql_mode no estricto), igual que desde las pantallas. La conexion es
	// persistente: el siguiente new xManejoBD vuelve a poner utf8.
	if (!$bd->bd->set_charset('utf8mb4')) { error_log('asistente: no se pudo poner utf8mb4: ' . $bd->bd->error); }
	$op = isset($_GET['op']) ? (string)$_GET['op'] : '';
	$body = json_decode((string)file_get_contents('php://input'), true);
	if (!is_array($body)) { $body = array(); }
	$algoMal = 'Algo salió mal. Intenta de nuevo.';

	$idAccion = function () use ($body) {
		$v = isset($body['idaccion']) ? $body['idaccion'] : null;
		$id = (is_int($v) || (is_string($v) && ctype_digit($v))) ? (int)$v : 0;
		if ($id <= 0) { throw new AsisError('No encontré esa acción.'); }
		return $id;
	};

	try {
		$s = asisSesionFresca($bd, $s);
		switch ($op) {
			case 'estado':
				$conf = true;
				try { asisConfig(); } catch (AsisError $e) { $conf = false; }
				$acciones = array();
				if ($conf) {
					$sede = asisSedeActiva($bd, (int)$s['idsede']);
					if ($sede !== null && $sede['activo']) { $acciones = array_keys(asisAccionesPermitidas($s)); }
				}
				$datos = array('activo' => count($acciones) > 0, 'acciones' => $acciones);
				break;

			case 'mensaje':
				$texto = isset($body['texto']) && is_string($body['texto']) ? trim($body['texto']) : '';
				if ($texto === '') { throw new AsisError('Escribe tu consulta.'); }
				if (mb_strlen($texto, 'UTF-8') > 1000) { throw new AsisError('Tu mensaje es muy largo. Escribe hasta 1000 letras.'); }
				$idconv = isset($body['idconversacion']) && is_string($body['idconversacion']) ? strtolower(trim($body['idconversacion'])) : '';
				if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $idconv)) { $idconv = asisUuid(); }

				$cfg = asisConfig();
				$sede = asisSedeActiva($bd, (int)$s['idsede']);
				if ($sede === null || !$sede['activo']) { throw new AsisError('El asistente no está activo en este local.'); }
				// sin ninguna tarea permitida no se gasta IA (el boton ni aparece; esto frena un POST directo)
				if (!asisAccionesPermitidas($s)) { throw new AsisError('No tienes permiso para usar el asistente.'); }

				// una respuesta a la vez por usuario. GET_LOCK es de la conexion (persistente en prod): se suelta en
				// finally y, si PHP muere a medio camino (timeout), tambien al apagarse.
				$candado = 'asis_u_' . (int)$s['idusuario'];
				asisQ($bd, 'SELECT GET_LOCK(?, 0)', array($candado));
				if ((int)$bd->fetchColumn() !== 1) { throw new AsisError('Espera a que termine la respuesta anterior.'); }
				$candados = array($candado);
				$soltar = function () use ($bd, &$candados) {
					while ($n = array_pop($candados)) {
						try {
							asisQ($bd, 'SELECT RELEASE_LOCK(?)', array($n));
							$bd->fetchColumn();
						} catch (Throwable $e) {
							error_log('asistente: no se pudo soltar ' . $n . ': ' . $e->getMessage());
						}
					}
				};
				register_shutdown_function($soltar);
				try {
					// tope de esperas a la IA al mismo tiempo en todo el servidor (protege los procesos PHP-FPM)
					$cupo = asisCupoTomar($bd, (int)$cfg['simultaneas']);
					if ($cupo === null) {
						error_log('asistente: servidor lleno (' . (int)$cfg['simultaneas'] . ' respuestas a la vez)');
						throw new AsisError(ASIS_MSG_LLENO);
					}
					$candados[] = $cupo;
					asisTopes($bd, $s, $cfg);
					// IA falsa solo en pruebas por linea de comandos (test/asistente.endpoint.test.php), nunca en el servidor web
					$ia = (PHP_SAPI === 'cli' && isset($GLOBALS['__ASIS_IA_FAKE']) && is_callable($GLOBALS['__ASIS_IA_FAKE'])) ? $GLOBALS['__ASIS_IA_FAKE'] : 'asisIaClaude';
					$r = asisConversar($bd, $s, $idconv, $texto, $cfg, $ia);
				} finally {
					$soltar();
				}
				$datos = array('idconversacion' => $idconv, 'texto' => $r['texto'], 'opciones' => $r['opciones'], 'vista_previa' => $r['vista_previa']);
				break;

			case 'confirmar':
				$idaccion = $idAccion();
				// apagar la sede corta tambien lo pendiente
				$sede = asisSedeActiva($bd, (int)$s['idsede']);
				if ($sede === null || !$sede['activo']) { throw new AsisError('El asistente no está activo en este local.'); }
				$extra = array(); // solo textos (campos de la vista previa, p. ej. clave)
				if (isset($body['extra']) && is_array($body['extra'])) {
					foreach ($body['extra'] as $k => $v) {
						if (is_string($k) && (is_string($v) || is_int($v) || is_float($v))) { $extra[$k] = (string)$v; }
					}
				}
				asisQ($bd, 'SELECT accion FROM asistente_accion WHERE idaccion = ? AND idsede = ? AND idusuario = ?',
					array($idaccion, (int)$s['idsede'], (int)$s['idusuario']));
				$fila = $bd->fetchAll();
				if (!$fila) { throw new AsisError('No encontré esa acción.'); }
				// el permiso se revisa con la sesion de AHORA (pudo cambiar desde que la IA la propuso)
				$permitidas = asisAccionesPermitidas($s);
				if (!isset($permitidas[$fila[0]['accion']])) { throw new AsisError('No tienes permiso para esto.'); }
				$def = $permitidas[$fila[0]['accion']];

				$bd->beginTransaction();
				try {
					$t = asisAccionTomar($bd, $s, $idaccion); // ya hecha / cancelada / vencida: lanza y no se toca nada
				} catch (Throwable $e) {
					$bd->bd->rollback();
					throw $e;
				}
				try {
					$r = $def['ejecutar']($bd, $s, $t['datos'], $extra);
					$texto = (is_array($r) && isset($r['texto']) && is_string($r['texto']) && trim($r['texto']) !== '') ? $r['texto'] : 'Listo.';
					$refrescar = (is_array($r) && isset($r['refrescar']) && is_string($r['refrescar'])) ? $r['refrescar'] : null;
					asisQ($bd, 'UPDATE asistente_accion SET resultado = ? WHERE idaccion = ?',
						array(json_encode(array('texto' => $texto, 'refrescar' => $refrescar), ASIS_JSON_BD), $idaccion));
					asisMensajeGuardar($bd, $s, (string)$t['idconversacion'], 'assistant', $texto);
					$bd->xCommit();
				} catch (Throwable $e) {
					$bd->bd->rollback(); // vuelve a 'pendiente' y deshace lo que ejecutar alcanzo a escribir
					$msj = $e instanceof AsisError ? $e->getMessage() : $algoMal;
					if (!($e instanceof AsisError)) {
						error_log('asistente confirmar ' . $fila[0]['accion'] . ' #' . $idaccion . ': ' . get_class($e) . ': ' . $e->getMessage());
					}
					asisAccionCerrar($bd, $s, $idaccion, 'error', $msj);
					// al historial, para que la IA sepa en el siguiente turno que no se hizo y por que
					try {
						asisMensajeGuardar($bd, $s, (string)$t['idconversacion'], 'assistant', '[Acción #' . $idaccion . ' no se hizo: ' . $msj . ']');
					} catch (Throwable $e2) {
						error_log('asistente confirmar #' . $idaccion . ': no se guardo el error en el historial: ' . $e2->getMessage());
					}
					throw new AsisError($msj);
				}
				$datos = array('texto' => $texto, 'refrescar' => $refrescar);
				break;

			case 'cancelar':
				$idaccion = $idAccion();
				asisAccionCerrar($bd, $s, $idaccion, 'cancelada', 'Cancelado.');
				asisQ($bd, 'SELECT estado FROM asistente_accion WHERE idaccion = ? AND idsede = ? AND idusuario = ?',
					array($idaccion, (int)$s['idsede'], (int)$s['idusuario']));
				$fila = $bd->fetchAll();
				if (!$fila) { throw new AsisError('No encontré esa acción.'); }
				if ($fila[0]['estado'] === 'hecha') { throw new AsisError('Esta acción ya se hizo.'); }
				$datos = array('texto' => 'Cancelado.');
				break;

			default:
				throw new AsisError('Operación no válida.');
		}
		$resp = array('success' => true, 'datos' => $datos, 'error' => '');
	} catch (AsisError $e) {
		$resp = array('success' => false, 'datos' => null, 'error' => $e->getMessage());
	} catch (Throwable $e) {
		error_log('asistente op=' . $op . ': ' . get_class($e) . ': ' . $e->getMessage());
		$resp = array('success' => false, 'datos' => null, 'error' => $algoMal);
	}
	echo json_encode($resp, ASIS_IA_JSON);
