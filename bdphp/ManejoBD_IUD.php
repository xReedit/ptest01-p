<?php
// Guardado generico de formularios: POST con los campos de la tabla ?tb=... ; si viene Id<tabla> actualiza, si no inserta.
// Devuelve el id. Un campo "@campo" = no registrar si ya existe una fila con ese valor.
//
// Seguridad (2026-12): antes no pedia sesion y aceptaba cualquier tabla, columna y valor pegados al SQL (un POST
// cambiaba rol/clave de cualquier usuario de cualquier empresa). Ahora: sesion obligatoria, lista cerrada de tablas
// (las que usan las pantallas), nombres de columna validados, valores escapados, y sin el acceso C3 (panel de soporte)
// solo filas de la propia empresa. Tablas sin idorg/idsede (detalles) quedan solo con sesion.
require_once __DIR__ . '/SecurityGuard.php';
SecurityGuard::verificarAcceso();

include "ManejoBD.php";
$bd = new xManejoBD("restobar");

function iudNo($msg) {
	http_response_code(403);
	header('Content-Type: application/json');
	die(json_encode(array('success' => false, 'error' => 'ERR_FORBIDDEN: ' . $msg)));
}
function iudUno($bd, $sql, array $p) {
	$bd->prepare($sql);
	$bd->execute($p);
	return $bd->fetchColumn();
}

$IUD_TABLAS = array('almacen', 'cargo', 'categoria', 'cliente', 'colaborador', 'compra', 'comprobante', 'conf_print',
	'conf_print_adicionales', 'conf_print_detalle', 'contable_gasto_fijo', 'contable_gasto_variable', 'contable_ingreso_otro',
	'ie_caja', 'impresora', 'item', 'org', 'planilla_detalle', 'porcion', 'producto', 'proveedor', 'regla_carta', 'repartidor',
	'sede', 'tipo_comprobante_serie', 'tipo_consumo', 'us_cpc', 'usuario');
// x-usuarios recibe esta marca en vez de la clave (log.php op 403): si vuelve igual, la clave no se toca
define('IUD_CLAVE_SIN_CAMBIO', '*SIN_CAMBIO*');

$NomTabla = isset($_GET['tb']) ? (string)$_GET['tb'] : '';
if (!in_array($NomTabla, $IUD_TABLAS, true)) { iudNo('tabla no permitida'); }
$campoId = 'id' . $NomTabla;

$ido = (int)$_SESSION['ido'];
$acc = ',' . (isset($_SESSION['acc']) ? $_SESSION['acc'] : '') . ',';
$esSoporte = strpos($acc, ',C3,') !== false;
$esAdmin = isset($_SESSION['rol']) && (int)$_SESSION['rol'] === 1;

// campos: nombre validado, valor texto (los arreglos no se guardaban bien nunca: se ignoran)
$IdValTabla = '';
$campos = array();
$Campo_comparar = '';
$val_Campo_comparar = '';
foreach ($_POST as $nombre_campo => $valor) {
	if ($nombre_campo === 'no_post' || $nombre_campo === 'log') { continue; } // el log es solo por la huella
	if (!preg_match('/^@?[A-Za-z0-9_]{1,64}$/', $nombre_campo)) { iudNo('campo no valido'); }
	if (is_array($valor)) { continue; }
	$valor = (string)$valor;
	if (strtolower($nombre_campo) === $campoId) { $IdValTabla = $valor; continue; }
	if ($nombre_campo[0] === '@') {
		$nombre_campo = substr($nombre_campo, 1);
		$Campo_comparar = $nombre_campo;
		$val_Campo_comparar = $valor;
	}
	$campos[strtolower($nombre_campo)] = $valor;
}
if ($IdValTabla !== '' && !ctype_digit($IdValTabla)) { iudNo('id no valido'); }

if ($NomTabla === 'usuario') {
	if (isset($campos['pass']) && $campos['pass'] === IUD_CLAVE_SIN_CAMBIO) { unset($campos['pass']); }
	if (!$esSoporte) {
		if (!$esAdmin && strpos($acc, ',C2,') === false) { iudNo('sin acceso a usuarios'); }
		if (isset($campos['super'])) { iudNo('campo no permitido'); }
		if (!$esAdmin) {
			if (isset($campos['rol']) && (int)$campos['rol'] === 1) { iudNo('solo un administrador crea administradores'); }
			if ($IdValTabla !== '' && (int)iudUno($bd, 'SELECT rol FROM usuario WHERE idusuario = ?', array((int)$IdValTabla)) === 1) {
				iudNo('solo un administrador modifica a otro administrador');
			}
		}
	}
}

// filas de la propia empresa (el panel de soporte C3 trabaja con todas)
if (!$esSoporte) {
	$bd->prepare('SHOW COLUMNS FROM `' . $NomTabla . '`');
	$bd->execute();
	$cols = array_map(function ($c) { return strtolower($c['Field']); }, $bd->fetchAll());
	$tieneOrg = in_array('idorg', $cols, true);
	$tieneSede = in_array('idsede', $cols, true);
	if (isset($campos['idorg']) && $tieneOrg && (int)$campos['idorg'] !== $ido) { iudNo('otra empresa'); }
	if (isset($campos['idsede']) && $tieneSede && (int)iudUno($bd, 'SELECT idorg FROM sede WHERE idsede = ?', array((int)$campos['idsede'])) !== $ido) {
		iudNo('otra empresa');
	}
	if ($IdValTabla !== '') {
		if ($NomTabla === 'org') {
			$deOrg = (int)$IdValTabla;
		} elseif ($tieneOrg) {
			$deOrg = (int)iudUno($bd, "SELECT idorg FROM `$NomTabla` WHERE `$campoId` = ?", array((int)$IdValTabla));
		} elseif ($tieneSede) {
			$deOrg = (int)iudUno($bd, "SELECT s.idorg FROM `$NomTabla` t JOIN sede s ON s.idsede = t.idsede WHERE t.`$campoId` = ?", array((int)$IdValTabla));
		} else {
			$deOrg = $ido; // ponytail: tablas de detalle sin idorg/idsede, solo sesion; validar por su cabecera si hace falta
		}
		if ($deOrg !== $ido) { iudNo('otra empresa'); }
	}
}

$esc = function ($v) use ($bd) { return '"' . $bd->bd->real_escape_string($v) . '"'; };

if ($Campo_comparar !== '') {
	$resultado = $bd->xDevolverUnDato("select `$Campo_comparar` from `$NomTabla` where `$Campo_comparar`=" . $esc($val_Campo_comparar));
	if ($resultado != "") {
		$txt = json_encode($Campo_comparar . ': ' . $resultado . ' YA EXISTE. NO SE REGISTRO. VERIFIQUE LOS DATOS.', JSON_HEX_TAG);
		echo '<script>alert(' . $txt . '); history.back();</script>';
		return;
	}
}

if ($IdValTabla === '') { // nuevo
	$xSql = "INSERT INTO `$NomTabla` (`" . implode('`, `', array_keys($campos)) . "`) VALUES (" . implode(', ', array_map($esc, array_values($campos))) . ")";
	$bd->xConsulta2($xSql);
	$UltimoId = $bd->xDevolverUnDato("SELECT LAST_INSERT_ID()");
	$_SESSION['UltimoId'] = $UltimoId;
	print $UltimoId;
} else { // actualiza
	if (!$campos) { print $IdValTabla; return; }
	$set = array();
	foreach ($campos as $c => $v) { $set[] = "`$c` = " . $esc($v); }
	$xSql = "UPDATE `$NomTabla` SET " . implode(', ', $set) . " WHERE `$campoId` = " . (int)$IdValTabla;
	$bd->xConsulta2($xSql);
	print $IdValTabla;
}
