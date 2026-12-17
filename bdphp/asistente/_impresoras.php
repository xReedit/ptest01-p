<?php
// Asistente IA - piezas comunes de las acciones de impresoras (impresoras, asignar_impresora, reglas_impresora_area).
// Pantalla: Configuraciones > DESPACHO E IMPRESORAS (app/page/x-configuraciones/x-configuraciones.html).
// NUNCA devuelve ni muestra la columna ip (puede traer usuario:clave de una ruta compartida).

// papel_size: 0 = 80 mm, 1 = 58 mm (select_papel_zona)
const ASIS_IMP_PAPEL = array('80mm' => 0, '58mm' => 1);

function asisImpPapelTexto($v): string {
	return (int)$v === 1 ? '58mm' : '80mm';
}

// zonas de despacho activas de la sede (local = 0), sin ip
function asisImpZonas($bd, array $s): array {
	asisQ($bd, 'SELECT idimpresora, descripcion, minutos_pedido, num_copias, var_size_font, var_margen_iz, papel_size
		FROM impresora WHERE idorg = ? AND idsede = ? AND estado = 0 AND local = 0 ORDER BY idimpresora',
		array((int)$s['idorg'], (int)$s['idsede']));
	$r = array();
	foreach ($bd->fetchAll() as $f) {
		$r[(int)$f['idimpresora']] = array('idimpresora' => (int)$f['idimpresora'], 'descripcion' => $f['descripcion'],
			'minutos' => trim((string)$f['minutos_pedido']) === '' ? 0 : (int)$f['minutos_pedido'], 'copias' => (int)$f['num_copias'],
			'tamano_letra' => (int)$f['var_size_font'], 'margen_izquierda' => (int)$f['var_margen_iz'], 'papel' => asisImpPapelTexto($f['papel_size']));
	}
	return $r;
}

// id => descripcion de TODAS las impresoras activas de la sede (zonas y locales), para mostrar nombres
function asisImpNombres($bd, array $s): array {
	asisQ($bd, 'SELECT idimpresora, descripcion, local FROM impresora WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY idimpresora',
		array((int)$s['idorg'], (int)$s['idsede']));
	$r = array();
	foreach ($bd->fetchAll() as $f) { $r[(int)$f['idimpresora']] = array('descripcion' => $f['descripcion'], 'local' => (int)$f['local'] === 1); }
	return $r;
}

// nombre para la persona: 0 = Ninguna; id que ya no existe (el legacy deja ids muertos) = (impresora borrada)
function asisImpNombre(array $nombres, $id): string {
	$id = (int)$id;
	if ($id === 0) { return 'Ninguna'; }
	return isset($nombres[$id]) ? $nombres[$id]['descripcion'] : '(impresora borrada)';
}

// entero > 0 (o >= 0 con $cero) y menor a mil millones; null si no
function asisImpEntero($v, bool $cero = false): ?int {
	if (is_int($v)) { $n = $v; }
	elseif (is_string($v) && preg_match('/^\s*\d{1,9}\s*$/', $v)) { $n = (int)$v; }
	elseif (is_float($v) && is_finite($v) && abs($v) < 1e9 && $v == floor($v)) { $n = (int)$v; }
	else { return null; }
	if (abs($n) >= 1e9) { return null; }
	return ($n > 0 || ($cero && $n === 0)) ? $n : null;
}

// reglas_impresora [{o, d}] -> limpias como las deja log_009.php op 52 (enteros > 0, o != d)
function asisImpReglas($json): array {
	$a = json_decode((string)$json, true);
	$r = array();
	foreach (is_array($a) ? $a : array() as $x) {
		if (!is_array($x) || !isset($x['o'], $x['d'])) { continue; }
		$o = (int)$x['o']; $d = (int)$x['d'];
		if ($o > 0 && $d > 0 && $o !== $d) { $r[] = array('o' => $o, 'd' => $d); }
	}
	return $r;
}

// areas de mesas activas como las carga log_009.php op 5001 (segun sede.mesas_alfanumerica)
function asisImpAreas($bd, array $s): array {
	asisQ($bd, 'SELECT mesas_alfanumerica FROM sede WHERE idsede = ? AND idorg = ?', array((int)$s['idsede'], (int)$s['idorg']));
	$alfa = (string)$bd->fetchColumn() === '1';
	$tipo = $alfa ? "tipo_mesa = 'alfanumerica'" : "(tipo_mesa IS NULL OR tipo_mesa = '' OR tipo_mesa = 'numerica')"; // texto fijo, no de la IA
	asisQ($bd, "SELECT idarea_mesa, titulo, reglas_impresora FROM area_mesa WHERE idsede = ? AND estado = 0 AND $tipo ORDER BY idarea_mesa",
		array((int)$s['idsede']));
	$r = array();
	foreach ($bd->fetchAll() as $f) {
		$r[(int)$f['idarea_mesa']] = array('idarea_mesa' => (int)$f['idarea_mesa'], 'titulo' => trim($f['titulo']), 'reglas' => asisImpReglas($f['reglas_impresora']));
	}
	return $r;
}

// consulta listar_impresoras: la MISMA en impresoras y asignar_impresora (el test exige descripcion y forma iguales)
function asisImpConsultaListar(): array {
	return array(
		'descripcion' => 'Zonas de despacho (impresoras) de este local: nombre, minutos, copias, tamaño de letra, margen y papel. No incluye las impresoras locales de cada computadora.',
		'esquema' => array('type' => 'object', 'properties' => (object)array()),
		'fn' => function ($bd, array $s, array $args) {
			return array_values(asisImpZonas($bd, $s));
		}
	);
}
