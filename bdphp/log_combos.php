<?php
	// Combos: plato de carta dentro de otro plato. Spec: docs/superpowers/specs/2026-11-23-combos-plato-en-combo-design.md
	// Migracion 093: item_ingrediente.iditem_ref + fn_combo_ref_valido(combo, plato).
	// Solo lectura. La sede y la organizacion salen de la sesion, nunca del request.
	require_once __DIR__ . '/SecurityGuard.php';
	SecurityGuard::verificarAcceso();
	header('Content-Type: application/json;charset=utf-8');
	header('Cache-Control: no-cache');
	date_default_timezone_set('America/Lima');
	include "ManejoBD.php";
	$bd = new xManejoBD("restobar");

	$op = isset($_GET['op']) ? $_GET['op'] : '';
	$g_ido = (int)(isset($_SESSION['ido']) ? $_SESSION['ido'] : 0);
	$g_idsede = (int)(isset($_SESSION['idsede']) ? $_SESSION['idsede'] : 0);

	const COMBOS_MAX_TEXTO = 80;

	function combosFilas($bd, $sql, $tipos, $args) {
		$bd->prepare($sql);
		$bd->bindParams($tipos, ...$args);
		$bd->stmt->execute();
		if ($bd->stmt->errno) { throw new Exception($bd->stmt->error); }
		return $bd->fetchAll();
	}
	// entero > 0 del query string, o 0 si no es valido
	function combosId($v) {
		return (is_string($v) && ctype_digit($v) && strlen($v) <= 10) ? (int)$v : 0;
	}

	try {
		switch ($op) {
			case 'platos_autocomplete':
				// GET ?op=platos_autocomplete&iditem=<combo>&q=<texto> -> [{value: iditem, label: descripcion, costo}]
				// Platos activos de la sede que se pueden usar dentro del combo (no el mismo, ni un plato que ya es combo,
				// ni un plato con grupos de opciones activos: migracion 100, dentro de fn_combo_ref_valido).
				$idcombo = combosId(isset($_GET['iditem']) ? $_GET['iditem'] : '');
				$q = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
				if ($idcombo <= 0 || $g_idsede <= 0 || $q === '' || mb_strlen($q, 'UTF-8') > COMBOS_MAX_TEXTO) {
					echo json_encode(array());
					exit;
				}
				$like = '%' . addcslashes($q, '%_\\') . '%';
				// indice item_idorg_IDX (idorg, idsede); el combo tambien debe ser de la sede
				$sql = "SELECT i.iditem AS value, i.descripcion AS label,
						ROUND(IFNULL(NULLIF(i.costo, ''), 0) + 0, 2) AS costo
					FROM item i
					WHERE i.idorg = ? AND i.idsede = ? AND i.estado = 0
						AND i.iditem <> ?
						AND i.descripcion LIKE ?
						AND EXISTS (SELECT 1 FROM item c WHERE c.iditem = ? AND c.idorg = i.idorg AND c.idsede = i.idsede)
						AND fn_combo_ref_valido(?, i.iditem) = 1
					ORDER BY i.descripcion
					LIMIT 30";
				$filas = combosFilas($bd, $sql, 'iiisii', array($g_ido, $g_idsede, $idcombo, $like, $idcombo, $idcombo));
				$out = array();
				foreach ($filas as $f) {
					$out[] = array('value' => (int)$f['value'], 'label' => $f['label'], 'costo' => (float)$f['costo']);
				}
				echo json_encode($out);
				break;

			default:
				http_response_code(400);
				echo json_encode(array('success' => false, 'datos' => null, 'error' => 'Operacion no valida'));
		}
	} catch (Exception $e) {
		error_log('log_combos.php op=' . $op . ': ' . $e->getMessage());
		http_response_code(500);
		echo json_encode(array('success' => false, 'datos' => null, 'error' => 'No se pudo completar. Intenta de nuevo.'));
	}
