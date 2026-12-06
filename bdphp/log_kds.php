<?php
	// KDS (zona de despacho theme 2): cortes de produccion + revision de platos eliminados.
	// Spec: docs/superpowers/specs/2026-11-27-kds-cortes-eliminados-design.md  |  Migracion 089 (SPs sp_kds_*).
	// Todas las listas de ids van validadas (enteros > 0, sin repetir, max KDS_MAX_IDS) y la sede sale de la sesion.
	require_once __DIR__ . '/SecurityGuard.php';
	SecurityGuard::verificarAcceso();
	header('Content-Type: application/json;charset=utf-8');
	header('Cache-Control: no-cache');
	date_default_timezone_set('America/Lima');
	include "ManejoBD.php";
	$bd = new xManejoBD("restobar");

	$op = isset($_GET['op']) ? $_GET['op'] : '';
	// Paginas falsas (CSRF): esta pantalla siempre manda JSON; un formulario de otro sitio no puede.
	if (stripos(isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '', 'application/json') !== 0) {
		http_response_code(415);
		echo json_encode(array('success' => false, 'datos' => null, 'error' => 'Solicitud no valida'));
		exit;
	}
	$g_idsede = (int)(isset($_SESSION['idsede']) ? $_SESSION['idsede'] : 0);
	$g_us = (int)(isset($_SESSION['idusuario']) ? $_SESSION['idusuario'] : 0);

	const KDS_MAX_IDS = 500;

	class ErrorUsuario extends Exception {}

	function jsonOut($ok, $datos = null, $error = '') {
		echo json_encode(array('success' => $ok, 'datos' => $datos, 'error' => $error));
		exit;
	}
	function leerBody() {
		$b = json_decode(file_get_contents('php://input'), true);
		return is_array($b) ? $b : array();
	}
	// "3,5|1,2": ids de impresora | tipos de consumo (js/kds.utils.js kdsZonaKey)
	function kdsZona($b) {
		$z = isset($b['zona_key']) ? $b['zona_key'] : null;
		if (!is_string($z) || strlen($z) > 120 || !preg_match('/^[0-9,]*\|[0-9,]*$/', $z)) { throw new ErrorUsuario('Datos no validos'); }
		return $z;
	}
	// lista de ids -> "1,2,3" (enteros > 0, sin repetir, 1..KDS_MAX_IDS)
	function kdsIds($b) {
		$v = isset($b['ids']) ? $b['ids'] : null;
		if (!is_array($v) || count($v) === 0 || count($v) > KDS_MAX_IDS) { throw new ErrorUsuario('Datos no validos'); }
		$ids = array();
		foreach ($v as $x) {
			if (!is_int($x) && !(is_string($x) && ctype_digit($x))) { throw new ErrorUsuario('Datos no validos'); }
			$n = (int)$x;
			if ($n <= 0) { throw new ErrorUsuario('Datos no validos'); }
			$ids[$n] = true;
		}
		return implode(',', array_keys($ids));
	}
	// CALL con un resultado; se consume todo (resultado + estado del CALL) para no dejar "Commands out of sync".
	function kdsLlamar($bd, $sql, $tipos, $args) {
		$st = $bd->bd->prepare($sql);
		if (!$st) { throw new Exception('prepare: ' . $bd->bd->error); }
		try {
			$st->bind_param($tipos, ...$args);
			if (!$st->execute()) { throw new Exception($st->error); }
			$res = $st->get_result();
			$filas = $res ? $res->fetch_all(MYSQLI_ASSOC) : array();
			if ($res) { $res->free(); }
			while ($st->more_results() && $st->next_result()) {
				$extra = $st->get_result();
				if ($extra) { $extra->free(); }
			}
			return $filas;
		} finally {
			$st->close();
		}
	}

	// Igual que kdsLlamar pero devuelve TODOS los resultados del CALL: [[filas], [filas], ...]
	function kdsLlamarVarios($bd, $sql, $tipos, $args) {
		$st = $bd->bd->prepare($sql);
		if (!$st) { throw new Exception('prepare: ' . $bd->bd->error); }
		try {
			$st->bind_param($tipos, ...$args);
			if (!$st->execute()) { throw new Exception($st->error); }
			$sets = array();
			do {
				$res = $st->get_result();
				if ($res) { $sets[] = $res->fetch_all(MYSQLI_ASSOC); $res->free(); }
			} while ($st->more_results() && $st->next_result());
			return $sets;
		} finally {
			$st->close();
		}
	}

	if ($g_idsede <= 0) { jsonOut(false, null, 'Sesion vencida'); }

	try {
		$b = leerBody();
		switch ($op) {
			// arma un corte con los platos que el chef ve en pantalla (el SP descarta los que no califican)
			case 'crear-corte': {
				$r = kdsLlamar($bd, "CALL sp_kds_corte_crear(?, ?, ?, ?)", 'issi', array($g_idsede, kdsZona($b), kdsIds($b), $g_us));
				$f = $r ? $r[0] : array('idkds_corte' => 0, 'numero' => 0, 'items' => 0);
				jsonOut(true, array('idkds_corte' => (int)$f['idkds_corte'], 'numero' => (int)$f['numero'], 'items' => (int)$f['items']));
			}

			// cortes de esta pantalla de las ultimas 12 h (una fila por plato del pedido)
			case 'listar-cortes': {
				jsonOut(true, kdsLlamar($bd, "CALL sp_kds_corte_listar(?, ?)", 'is', array($g_idsede, kdsZona($b))));
			}

			// el chef marca (salio=1) o desmarca (0) una linea del corte
			case 'marcar': {
				$idcorte = isset($b['idkds_corte']) ? (int)$b['idkds_corte'] : 0;
				if ($idcorte <= 0) { throw new ErrorUsuario('Datos no validos'); }
				$salio = (isset($b['salio']) && (int)$b['salio'] === 1) ? 1 : 0;
				$r = kdsLlamar($bd, "CALL sp_kds_corte_marcar(?, ?, ?, ?, ?)", 'iisii', array($g_idsede, $idcorte, kdsIds($b), $salio, $g_us));
				jsonOut(true, array('filas' => $r ? (int)$r[0]['filas'] : 0));
			}

			// estado actual de los platos vigilados (cantidad vigente, eliminado, pedido anulado)
			case 'revisar': {
				jsonOut(true, kdsLlamar($bd, "CALL sp_kds_revisar_detalle(?, ?)", 'is', array($g_idsede, kdsIds($b))));
			}

			// ritmo de la pantalla hoy (resumen del SP de estadisticas); cualquier usuario
			case 'ritmo-hoy': {
				$sets = kdsLlamarVarios($bd, "CALL sp_kds_estadisticas(?, ?, 'hoy', NULL, NULL)", 'is', array($g_idsede, kdsZona($b)));
				jsonOut(true, array('resumen' => (isset($sets[0]) && $sets[0]) ? $sets[0][0] : null));
			}

			// estadisticas completas: solo administradores; zona_key '' = todas las zonas
			case 'estadisticas': {
				if (!isset($_SESSION['rol']) || (int)$_SESSION['rol'] !== 1) {
					http_response_code(403);
					jsonOut(false, null, 'Solo administradores');
				}
				$periodo = isset($b['periodo']) ? $b['periodo'] : null;
				if (!is_string($periodo) || !in_array($periodo, array('hoy', 'ayer', '7d'), true)) { throw new ErrorUsuario('Datos no validos'); }
				$zk = (isset($b['zona_key']) && $b['zona_key'] === '') ? '' : kdsZona($b);
				$sets = kdsLlamarVarios($bd, "CALL sp_kds_estadisticas(?, ?, ?, NULL, NULL)", 'iss', array($g_idsede, $zk, $periodo));
				jsonOut(true, array(
					'resumen' => (isset($sets[0]) && $sets[0]) ? $sets[0][0] : null,
					'lentos' => isset($sets[1]) ? $sets[1] : array(),
					'por_hora' => isset($sets[2]) ? $sets[2] : array(),
					'por_zona' => isset($sets[3]) ? $sets[3] : array()
				));
			}

			default:
				jsonOut(false, null, 'Operacion no valida');
		}
	} catch (ErrorUsuario $e) {
		jsonOut(false, null, $e->getMessage());
	} catch (Throwable $e) {
		error_log('log_kds.php op=' . $op . ' sede ' . $g_idsede . ': ' . $e->getMessage());
		jsonOut(false, null, 'No se pudo guardar');
	}
