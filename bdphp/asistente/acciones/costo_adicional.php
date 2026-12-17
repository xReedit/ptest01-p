<?php
// Asistente IA - accion costo_adicional: agrega, cambia el importe o quita costos adicionales (taper, envase, costo
// de delivery) como Configuraciones > DATOS DE IMPRESION > COSTOS ADICIONALES (app/page/x-configuraciones/
// x-configuraciones.html: xAddAdicional -> ManejoBD_IUD tb=conf_print_adicionales; importe -> log.php op 2110;
// casilla Activo y la x -> estado = 1, las dos ocultan la fila). Contrato: plan del asistente, "Contrato de una accion".
// nivel 0 = POR ITEM (cuenta la seccion), 1 = POR PEDIDO (la seccion se ignora pero la tabla la exige).
// importe es varchar(5): maximo 99.99.

$asisConfPrint = function ($bd, array $s) {
	asisQ($bd, 'SELECT idconf_print FROM conf_print WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY idconf_print LIMIT 1',
		array((int)$s['idorg'], (int)$s['idsede']));
	$r = $bd->fetchAll();
	return $r ? (int)$r[0]['idconf_print'] : null;
};

$asisCostos = function ($bd, array $s) use ($asisConfPrint) {
	$conf = $asisConfPrint($bd, $s);
	if ($conf === null) { return array(); }
	asisQ($bd, 'SELECT a.idconf_print_adicionales AS id, a.descripcion, a.importe, a.nivel, a.idtipo_consumo, a.idseccion,
			t.descripcion AS tipo_consumo, sc.descripcion AS seccion
		FROM conf_print_adicionales a
		JOIN tipo_consumo t ON t.idtipo_consumo = a.idtipo_consumo
		JOIN seccion sc ON sc.idseccion = a.idseccion
		WHERE a.idconf_print = ? AND a.estado = 0 ORDER BY a.descripcion, t.descripcion, sc.descripcion', array($conf));
	$r = array();
	foreach ($bd->fetchAll() as $f) {
		$r[] = array('id' => (int)$f['id'], 'descripcion' => $f['descripcion'], 'tipo_consumo' => $f['tipo_consumo'],
			'por' => (int)$f['nivel'] === 1 ? 'pedido' : 'item', 'seccion' => (int)$f['nivel'] === 1 ? '' : $f['seccion'],
			'importe' => $f['importe'], 'idtipo_consumo' => (int)$f['idtipo_consumo'], 'idseccion' => (int)$f['idseccion'], 'nivel' => (int)$f['nivel']);
	}
	return $r;
};

$asisEnteros = function ($v): array {
	$r = array();
	foreach (is_array($v) ? $v : array($v) as $x) {
		if (is_int($x) && $x > 0) { $r[$x] = $x; }
		elseif (is_string($x) && ctype_digit(trim($x)) && (int)$x > 0) { $r[(int)$x] = (int)$x; }
	}
	return array_values($r);
};

$asisImporte = function ($v): ?string {
	$n = asisNum($v);
	if ($n === null || $n <= 0 || $n > 99.99) { return null; }
	return number_format($n, 2, '.', '');
};

$armarAgregar = function ($bd, array $s, array $datos, int $conf) use ($asisCostos, $asisEnteros, $asisImporte) {
	$err = function ($m) { return array('errores' => array($m)); };
	$o = (int)$s['idorg']; $sd = (int)$s['idsede'];

	$des = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string)(isset($datos['descripcion']) && is_string($datos['descripcion']) ? $datos['descripcion'] : ''))), 'UTF-8');
	if ($des === '') { return $err('Falta el nombre del costo (por ejemplo TAPER).'); }
	if (mb_strlen($des, 'UTF-8') > 50) { return $err('El nombre es muy largo (máximo 50 letras).'); }

	$imp = $asisImporte(isset($datos['importe']) ? $datos['importe'] : null);
	if ($imp === null) { return $err('El importe debe ser mayor a 0 y como máximo S/ 99.99.'); }

	// uno o varios tipos de consumo (Para llevar y Delivery): una fila por tipo y seccion
	$idtc = $asisEnteros(isset($datos['idtipos_consumo']) ? $datos['idtipos_consumo'] : array());
	if (!$idtc) { return $err('¿Para qué tipo de consumo? Usa listar_tipos_consumo.'); }
	$marcas = implode(',', array_fill(0, count($idtc), '?'));
	asisQ($bd, "SELECT idtipo_consumo, descripcion FROM tipo_consumo WHERE idorg = ? AND idsede = ? AND estado = 0 AND idtipo_consumo IN ($marcas)
		ORDER BY idtipo_consumo", array_merge(array($o, $sd), $idtc));
	$tcs = $bd->fetchAll();
	if (count($tcs) !== count($idtc)) { return $err('Alguno de esos tipos de consumo no es de tu local. Usa listar_tipos_consumo.'); }

	$por = isset($datos['por']) && is_string($datos['por']) ? strtolower(trim($datos['por'])) : '';
	if (!in_array($por, array('item', 'pedido'), true)) { return $err('¿Se cobra por cada producto o una vez por pedido?'); }
	$nivel = $por === 'pedido' ? 1 : 0;

	// secciones: por item las pedidas; por pedido la primera del local (la pantalla manda la del select, se ignora al cobrar)
	if ($nivel === 0) {
		$ids = $asisEnteros(isset($datos['idsecciones']) ? $datos['idsecciones'] : array());
		if (!$ids) { return $err('¿En qué secciones de la carta se cobra? Usa listar_secciones.'); }
		$marcas = implode(',', array_fill(0, count($ids), '?'));
		asisQ($bd, "SELECT idseccion, descripcion FROM seccion WHERE idorg = ? AND idsede = ? AND estado = 0 AND idseccion IN ($marcas) ORDER BY descripcion",
			array_merge(array($o, $sd), $ids));
		$secs = $bd->fetchAll();
		if (count($secs) !== count($ids)) { return $err('Alguna de esas secciones no es de tu local. Usa listar_secciones.'); }
	} else {
		asisQ($bd, 'SELECT idseccion, descripcion FROM seccion WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY descripcion LIMIT 1', array($o, $sd));
		$secs = $bd->fetchAll();
		if (!$secs) { return $err('Tu local todavía no tiene secciones en la carta.'); }
	}

	// lo que ya existe igual (mismo nombre, tipo de consumo y por; por item: misma seccion) no se duplica
	$avisos = array(); $nuevas = array(); $usadosTc = array(); $usadasSec = array();
	$existentes = $asisCostos($bd, $s);
	foreach ($tcs as $tc) {
		foreach ($secs as $sec) {
			$dup = null;
			foreach ($existentes as $e) {
				if (mb_strtoupper(trim($e['descripcion']), 'UTF-8') === $des && $e['idtipo_consumo'] === (int)$tc['idtipo_consumo']
					&& $e['nivel'] === $nivel && ($nivel === 1 || $e['idseccion'] === (int)$sec['idseccion'])) { $dup = $e; }
			}
			if ($dup !== null) {
				$avisos[] = "Ya existe en {$tc['descripcion']}" . ($nivel === 0 ? ', ' . $sec['descripcion'] : '') . " a S/ {$dup['importe']}: no se duplica.";
				continue;
			}
			$nuevas[] = array('idtipo_consumo' => (int)$tc['idtipo_consumo'], 'idseccion' => (int)$sec['idseccion']);
			$usadosTc[$tc['descripcion']] = true; $usadasSec[$sec['descripcion']] = true;
		}
	}
	if (!$nuevas) { return $err('Ese costo ya existe. Si quieres cambiar el importe, dímelo.'); }

	$filas = array(array('Costo', $des), array('Importe', "S/ $imp"), array('Tipo de consumo', implode(', ', array_keys($usadosTc))),
		array('Se cobra', $nivel === 1 ? 'Una vez por pedido' : 'Por cada producto'));
	if ($nivel === 0) { $filas[] = array('Secciones', implode(', ', array_keys($usadasSec))); }

	$norm = array('operacion' => 'agregar', 'descripcion' => $des, 'importe' => $imp,
		'idtipos_consumo' => array_map(function ($x) { return (int)$x['idtipo_consumo']; }, $tcs), 'por' => $por);
	if ($nivel === 0) { $norm['idsecciones'] = array_map(function ($x) { return (int)$x['idseccion']; }, $secs); }
	return array(
		'datos' => $norm,
		'plan' => array('conf' => $conf, 'descripcion' => $des, 'importe' => $imp, 'nivel' => $nivel, 'filas' => $nuevas),
		'vista_previa' => array('titulo' => 'Agregar costo adicional', 'filas' => $filas, 'avisos' => $avisos, 'campos' => (object)array())
	);
};

$armarCambiar = function ($bd, array $s, array $datos, string $op) use ($asisCostos, $asisEnteros, $asisImporte) {
	$err = function ($m) { return array('errores' => array($m)); };
	$ids = $asisEnteros(isset($datos['ids']) ? $datos['ids'] : array());
	if (!$ids) { return $err('¿Cuál costo? Usa listar_costos_adicionales.'); }
	$todos = array();
	foreach ($asisCostos($bd, $s) as $e) { $todos[$e['id']] = $e; }
	$elegidos = array();
	foreach ($ids as $id) {
		if (!isset($todos[$id])) { return $err('No encontré ese costo en tu local. Usa listar_costos_adicionales.'); }
		$elegidos[] = $todos[$id];
	}
	$imp = null;
	if ($op === 'cambiar_importe') {
		$imp = $asisImporte(isset($datos['importe']) ? $datos['importe'] : null);
		if ($imp === null) { return $err('El importe debe ser mayor a 0 y como máximo S/ 99.99.'); }
	}
	$filas = array();
	foreach ($elegidos as $e) {
		$donde = $e['tipo_consumo'] . ', ' . ($e['por'] === 'pedido' ? 'por pedido' : $e['seccion']);
		$filas[] = array($e['descripcion'] . " ($donde)", $op === 'quitar' ? "S/ {$e['importe']} → se quita" : "S/ {$e['importe']} → S/ $imp");
	}
	$norm = array('operacion' => $op, 'ids' => $ids);
	if ($imp !== null) { $norm['importe'] = $imp; }
	return array(
		'datos' => $norm,
		'plan' => array('ids' => $ids, 'importe' => $imp),
		'vista_previa' => array('titulo' => $op === 'quitar' ? 'Quitar costo adicional' : 'Cambiar importe', 'filas' => $filas,
			'avisos' => $op === 'quitar' ? array('Deja de cobrarse y sale de la lista.') : array(), 'campos' => (object)array())
	);
};

$armar = function ($bd, array $s, array $datos) use ($asisConfPrint, $armarAgregar, $armarCambiar) {
	$op = isset($datos['operacion']) && is_string($datos['operacion']) ? $datos['operacion'] : '';
	if (!in_array($op, array('agregar', 'cambiar_importe', 'quitar'), true)) { return array('errores' => array('¿Agregar, cambiar el importe o quitar?')); }
	foreach (array('idtipos_consumo', 'idsecciones', 'ids') as $k) {
		if (isset($datos[$k]) && is_array($datos[$k]) && count($datos[$k]) > 50) { return array('errores' => array('Son demasiados a la vez (máximo 50). Hazlo por partes.')); }
	}
	$conf = $asisConfPrint($bd, $s);
	if ($conf === null) { return array('errores' => array('Primero guarda los datos de impresión del local (Configuraciones > DATOS DE IMPRESION > Guardar Cambios).')); }
	return $op === 'agregar' ? $armarAgregar($bd, $s, $datos, $conf) : $armarCambiar($bd, $s, $datos, $op);
};

return array(
	'nombre' => 'costo_adicional',
	'descripcion' => 'Costos adicionales que se suman a la cuenta según el tipo de consumo: taper o envase por cada '
		. 'producto de una sección (por "item"), o un monto fijo por pedido como el costo de delivery (por "pedido"). '
		. 'operacion "agregar": pide nombre, importe, tipos de consumo (listar_tipos_consumo; pueden ser varios: usa preguntar con varias = true), si es por item o por pedido '
		. 'y, si es por item, en qué secciones (listar_secciones; pueden ser varias). '
		. 'operacion "cambiar_importe" o "quitar": usa listar_costos_adicionales y manda los ids (un mismo costo puede '
		. 'tener una fila por sección: si piden cambiar "el taper", manda todas sus filas).',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'operacion' => array('type' => 'string', 'enum' => array('agregar', 'cambiar_importe', 'quitar')),
			'descripcion' => array('type' => 'string', 'description' => 'agregar: nombre del costo, por ejemplo TAPER'),
			'importe' => array('type' => array('string', 'number'), 'description' => 'agregar y cambiar_importe: soles, máximo 99.99'),
			'idtipos_consumo' => array('type' => 'array', 'items' => array('type' => 'integer'), 'description' => 'agregar: uno o varios, de listar_tipos_consumo'),
			'por' => array('type' => 'string', 'enum' => array('item', 'pedido'), 'description' => 'agregar: por cada producto o una vez por pedido'),
			'idsecciones' => array('type' => 'array', 'items' => array('type' => 'integer'), 'description' => 'agregar por item: de listar_secciones'),
			'ids' => array('type' => 'array', 'items' => array('type' => 'integer'), 'description' => 'cambiar_importe y quitar: de listar_costos_adicionales')
		),
		'required' => array('operacion')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'C1');
	},
	'consultas' => array(
		'listar_costos_adicionales' => array(
			'descripcion' => 'Costos adicionales que hoy se cobran en este local.',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) use ($asisCostos) {
				return array_map(function ($e) {
					return array('id' => $e['id'], 'descripcion' => $e['descripcion'], 'tipo_consumo' => $e['tipo_consumo'],
						'por' => $e['por'], 'seccion' => $e['seccion'], 'importe' => $e['importe']);
				}, $asisCostos($bd, $s));
			}
		),
		'listar_tipos_consumo' => array(
			'descripcion' => 'Tipos de consumo de este local (Consumir en el local, Para llevar, Delivery...).',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) {
				asisQ($bd, 'SELECT idtipo_consumo, descripcion FROM tipo_consumo WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY idtipo_consumo',
					array((int)$s['idorg'], (int)$s['idsede']));
				return array_map(function ($f) { return array('idtipo_consumo' => (int)$f['idtipo_consumo'], 'descripcion' => $f['descripcion']); }, $bd->fetchAll());
			}
		),
		'listar_secciones' => array(
			'descripcion' => 'Secciones de la carta de este local (Entradas, Fondos, Bebidas...).',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) {
				asisQ($bd, 'SELECT idseccion, descripcion FROM seccion WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY sec_orden, idseccion',
					array((int)$s['idorg'], (int)$s['idsede']));
				return array_map(function ($f) { return array('idseccion' => (int)$f['idseccion'], 'descripcion' => $f['descripcion']); }, $bd->fetchAll());
			}
		)
	),
	'validar' => function ($bd, array $s, array $datos) use ($armar) {
		$r = $armar($bd, $s, $datos);
		if (isset($r['errores'])) { return array('errores' => $r['errores']); }
		return array('datos' => $r['datos'], 'vista_previa' => $r['vista_previa']);
	},
	'ejecutar' => function ($bd, array $s, array $datos, array $extra) use ($armar) {
		$r = $armar($bd, $s, $datos);
		if (isset($r['errores'])) { throw new AsisError($r['errores'][0]); }
		$p = $r['plan'];
		if ($datos['operacion'] === 'agregar') {
			foreach ($p['filas'] as $x) {
				asisQ($bd, 'INSERT INTO conf_print_adicionales (idconf_print, descripcion, importe, idtipo_consumo, idseccion, nivel, estado)
					VALUES (?, ?, ?, ?, ?, ?, 0)', array($p['conf'], $p['descripcion'], $p['importe'], $x['idtipo_consumo'], $x['idseccion'], $p['nivel']));
			}
			return array('texto' => "Listo. Ya se cobra {$p['descripcion']} a S/ {$p['importe']}.");
		}
		$marcas = implode(',', array_fill(0, count($p['ids']), '?'));
		if ($datos['operacion'] === 'quitar') {
			asisQ($bd, "UPDATE conf_print_adicionales SET estado = 1 WHERE idconf_print_adicionales IN ($marcas)", $p['ids']);
			return array('texto' => 'Listo. Ya no se cobra.');
		}
		asisQ($bd, "UPDATE conf_print_adicionales SET importe = ? WHERE idconf_print_adicionales IN ($marcas)", array_merge(array($p['importe']), $p['ids']));
		return array('texto' => "Listo. Ahora se cobra S/ {$p['importe']}.");
	}
);
