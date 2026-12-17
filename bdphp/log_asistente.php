<?php
	// Asistente IA del POS: endpoint del chat. POST JSON, sobre {success, datos, error}.
	// Plan: docs/superpowers/plans/2026-11-30-asistente-ia-pos.md (Task 7)  -  Deploy: plan/ASISTENTE-IA-DEPLOY.md
	// op=estado    -> {activo, acciones: [nombre]}  (activo=false sin config, sede apagada o sin acciones permitidas; no llama a la IA)
	// op=mensaje   {idconversacion?, texto, adjunto?: {nombre, texto}} -> {idconversacion, texto, opciones, varias, vista_previa}
	// op=adjunto   POST multipart: archivo (foto o PDF, 8 MB), idconversacion? -> {idconversacion, texto}
	//              La IA transcribe el archivo y devuelve el texto; el panel lo manda luego en op=mensaje como adjunto
	//              (mismo camino que un Excel leido en el navegador). El archivo no sale del temporal de PHP.
	// op=confirmar {idaccion, extra: {clave?}} -> {texto, refrescar}   (aqui se escribe; la IA nunca escribe)
	// op=cancelar  {idaccion} -> {texto: 'Cancelado.'}
	// idorg/idsede/idusuario/rol/acc salen de la sesion (asisSesion). AsisError -> su texto; otro error -> texto generico + error_log.
	// La clave de un usuario nuevo llega solo en extra.clave: no se guarda en asistente_accion ni en asistente_mensaje.
	// Sin funciones con nombre (solo closures): test/asistente.endpoint.test.php incluye este archivo varias veces en
	// el mismo proceso para simular peticiones seguidas sobre la misma transaccion de prueba.
	require_once __DIR__ . '/SecurityGuard.php';
	SecurityGuard::verificarAcceso();
	// solo el panel (jQuery pone X-Requested-With en el mismo sitio): un formulario de otra pagina no llega
	if (PHP_SAPI !== 'cli' && (isset($_SERVER['HTTP_X_REQUESTED_WITH']) ? $_SERVER['HTTP_X_REQUESTED_WITH'] : '') !== 'XMLHttpRequest') {
		http_response_code(403);
		header('Content-Type: application/json;charset=utf-8');
		die(json_encode(array('success' => false, 'error' => 'ERR_FORBIDDEN')));
	}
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

	// botones bajo una respuesta: {texto, ruta '#/...' (pantalla del POS) o url 'https://...' (pestaña nueva)}; lo demas se descarta
	$filtrarEnlaces = function ($lista) {
		$r = array();
		foreach (is_array($lista) ? $lista : array() as $en) {
			$ir = isset($en['ruta']) ? (string)$en['ruta'] : (isset($en['url']) ? (string)$en['url'] : '');
			if (isset($en['texto']) && is_string($en['texto']) && preg_match('~^(#/[\w/?=&-]+|https://[\w.-]+(/[\w/.-]*)?)$~', $ir)) {
				$r[] = array('texto' => $en['texto'], strpos($ir, '#/') === 0 ? 'ruta' : 'url' => $ir);
			}
		}
		return $r;
	};
	$idConv = function ($v) {
		$id = is_string($v) ? strtolower(trim($v)) : '';
		return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id) ? $id : asisUuid();
	};

	// config + sede activa + alguna tarea permitida: lo mismo antes de gastar IA (mensaje y adjunto)
	$puedeUsarIa = function () use ($bd, &$s) {
		$cfg = asisConfig();
		$sede = asisSedeActiva($bd, (int)$s['idsede']);
		if ($sede === null || !$sede['activo']) { throw new AsisError('El asistente no está activo en este local.'); }
		// sin ninguna tarea permitida no se gasta IA (el boton ni aparece; esto frena un POST directo)
		if (!asisAccionesPermitidas($s)) { throw new AsisError('No tienes permiso para usar el asistente.'); }
		return $cfg;
	};

	// corre $fn($ia) con el turno del usuario y un cupo del servidor tomados, y revisa los topes del dia.
	// $ia = funcion que llama a la IA (falsa solo en pruebas por linea de comandos, nunca en el servidor web)
	$conTurno = function (array $cfg, string $idconv, callable $fn) use ($bd, &$s) {
		// una respuesta a la vez por usuario. GET_LOCK es de la conexion (persistente en prod): se suelta en
		// finally y, si PHP muere a medio camino (timeout), tambien al apagarse.
		$candado = 'asis_u_' . (int)$s['idusuario'];
		asisQ($bd, 'SELECT GET_LOCK(?, 0)', array($candado));
		if ((int)$bd->fetchColumn() !== 1) { throw new AsisError('Espera a que termine la respuesta anterior.'); }
		$candados = array($candado);
		$soltar = function () use ($bd, &$candados) {
			while ($n = array_pop($candados)) {
				try {
					if ($n instanceof Closure) { $n(); continue; } // la marca de uso (se pone despues de los candados: sale primero)
					asisQ($bd, 'SELECT RELEASE_LOCK(?)', array($n));
					$bd->fetchColumn();
				} catch (Throwable $e) {
					error_log('asistente: no se pudo soltar ' . (is_string($n) ? $n : 'marca de uso') . ': ' . $e->getMessage());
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
			// marca de uso ANTES de llamar a la IA (fila 'assistant' vacia, cuenta en ASIS_SQL_USO_DIA): si la IA falla o
			// se corta por tiempo, el intento ya pagado igual cuenta para el tope. Si el turno dejo su propia fila de uso
			// (mensaje o tokens del archivo, aunque luego falle) la marca sobra y se borra.
			asisMensajeGuardar($bd, $s, $idconv, 'assistant', '');
			$marca = (int)$bd->lastInsertId();
			$candados[] = function () use ($bd, &$s, $idconv, $marca) {
				asisQ($bd, 'SELECT COUNT(*) FROM asistente_mensaje WHERE idconversacion = ? AND idsede = ? AND id > ?', array($idconv, (int)$s['idsede'], $marca));
				if ((int)$bd->fetchColumn() > 0) { asisQ($bd, 'DELETE FROM asistente_mensaje WHERE id = ? AND idsede = ?', array($marca, (int)$s['idsede'])); }
			};
			// IA falsa solo en pruebas por linea de comandos (test/asistente.endpoint.test.php), nunca en el servidor web
			$ia = (PHP_SAPI === 'cli' && isset($GLOBALS['__ASIS_IA_FAKE']) && is_callable($GLOBALS['__ASIS_IA_FAKE'])) ? $GLOBALS['__ASIS_IA_FAKE'] : ($cfg['proveedor'] === 'openai' ? 'asisIaOpenai' : 'asisIaClaude');
			return $fn($ia);
		} finally {
			$soltar();
		}
	};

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
				$adjunto = asisAdjuntoValidar(isset($body['adjunto']) ? $body['adjunto'] : null);
				if ($texto === '' && $adjunto) { $texto = ASIS_ADJ_TEXTO; }
				if ($texto === '') { throw new AsisError('Escribe tu consulta.'); }
				if (mb_strlen($texto, 'UTF-8') > 1000) { throw new AsisError('Tu mensaje es muy largo. Escribe hasta 1000 letras.'); }
				$idconv = $idConv(isset($body['idconversacion']) ? $body['idconversacion'] : null);

				$cfg = $puedeUsarIa();
				$r = $conTurno($cfg, $idconv, function ($ia) use ($bd, &$s, $idconv, $texto, $cfg, $adjunto) {
					return asisConversar($bd, $s, $idconv, $texto, $cfg, $ia, $adjunto);
				});
				$datos = array('idconversacion' => $idconv, 'texto' => $r['texto'], 'opciones' => $r['opciones'], 'varias' => !empty($r['varias']), 'vista_previa' => $r['vista_previa']);
				$en = $filtrarEnlaces(isset($r['enlaces']) ? $r['enlaces'] : null);
				if ($en) { $datos['enlaces'] = $en; }
				break;

			case 'adjunto':
				$cfg = $puedeUsarIa();
				$idconv = $idConv(isset($_POST['idconversacion']) ? $_POST['idconversacion'] : null);
				$a = isset($_FILES['archivo']) && is_array($_FILES['archivo']) ? $_FILES['archivo'] : null;
				$err = $a && isset($a['error']) ? (int)$a['error'] : UPLOAD_ERR_NO_FILE;
				// sin $_FILES y con cuerpo: paso post_max_size de PHP
				if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE
					|| (!$a && isset($_SERVER['CONTENT_LENGTH']) && (int)$_SERVER['CONTENT_LENGTH'] > ASIS_ADJ_BYTES)) {
					throw new AsisError(ASIS_ADJ_MSG_PESADO);
				}
				$tmp = $a && isset($a['tmp_name']) && is_string($a['tmp_name']) ? $a['tmp_name'] : '';
				// por linea de comandos (pruebas) no hay subida real: basta que el temporal exista
				$subido = $tmp !== '' && (PHP_SAPI === 'cli' ? is_file($tmp) : is_uploaded_file($tmp));
				if ($err !== UPLOAD_ERR_OK || !$subido) { throw new AsisError('No llegó el archivo. Vuelve a elegirlo.'); }
				if (filesize($tmp) > ASIS_ADJ_BYTES) { throw new AsisError(ASIS_ADJ_MSG_PESADO); }
				$mime = asisAdjuntoTipo($tmp);

				$texto = $conTurno($cfg, $idconv, function ($ia) use ($bd, &$s, $idconv, $cfg, $tmp, $mime) {
					return asisAdjuntoTranscribir($bd, $s, $idconv, $cfg, $tmp, $mime, $ia);
				});
				$datos = array('idconversacion' => $idconv, 'texto' => $texto);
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
					// botones bajo la respuesta: {texto, ruta '#/...' (pantalla del POS) o url 'https://...' (pestaña nueva)}
					$enlaces = $filtrarEnlaces(is_array($r) && isset($r['enlaces']) ? $r['enlaces'] : null);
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
				if ($enlaces) { $datos['enlaces'] = $enlaces; }
				// receta de un archivo: el panel pide solo el siguiente plato (si ya estan todos, la IA lo dice y no propone)
				if ($fila[0]['accion'] === 'armar_receta') {
					if (asisConvTieneArchivo($bd, $s, (string)$t['idconversacion'])) { $datos['seguir'] = ASIS_ADJ_SEGUIR; }
				}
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
