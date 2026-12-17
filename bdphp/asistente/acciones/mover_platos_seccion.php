<?php
// Asistente IA - accion mover_platos_seccion: pasa platos de la carta a otra seccion (existente o nueva), como
// Elaborar carta > Guardar Cambios (log.php op 204: carta_lista ON DUPLICATE KEY UPDATE idseccion/sec_orden con el
// MISMO idcarta_lista: stock, historial y pedidos siguen apuntando a la misma fila).
// Uso tipico: taper distinto para unos platos -> seccion aparte con su propio costo adicional.
// La seccion nueva copia la impresora y la configuracion de la seccion de donde salen los platos.
// Usa las consultas buscar_plato / listar_secciones de agregar_plato (mismo permiso A1).

$asisMoverEnteros = function ($v): array {
	$r = array();
	foreach (is_array($v) ? $v : array($v) as $x) {
		if (is_int($x) && $x > 0) { $r[$x] = $x; }
		elseif (is_string($x) && ctype_digit(trim($x)) && (int)$x > 0) { $r[(int)$x] = (int)$x; }
	}
	return array_values($r);
};

$armar = function ($bd, array $s, array $datos) use ($asisMoverEnteros) {
	$err = function ($m) { return array('errores' => array($m)); };
	$o = (int)$s['idorg']; $sd = (int)$s['idsede'];

	$ids = $asisMoverEnteros(isset($datos['iditems']) ? $datos['iditems'] : array());
	if (!$ids) { return $err('¿Qué platos muevo? Usa buscar_plato o listar_platos_seccion.'); }
	if (count($ids) > 50) { return $err('Son muchos platos: muévelos en grupos de hasta 50.'); }

	// filas de la carta de esos platos (todas las cartas activas del local)
	$marcas = implode(',', array_fill(0, count($ids), '?'));
	asisQ($bd, "SELECT cl.idcarta_lista, cl.iditem, cl.idseccion, i.descripcion AS plato, sc.descripcion AS seccion
		FROM carta_lista cl
		JOIN carta c ON c.idcarta = cl.idcarta AND c.idorg = ? AND c.idsede = ? AND c.estado = 0
		JOIN item i ON i.iditem = cl.iditem AND i.idorg = ? AND i.idsede = ?
		JOIN seccion sc ON sc.idseccion = cl.idseccion
		WHERE cl.iditem IN ($marcas) ORDER BY i.descripcion, cl.idcarta_lista", array_merge(array($o, $sd, $o, $sd), $ids));
	$filas = $bd->fetchAll();
	$vistos = array();
	foreach ($filas as $f) { $vistos[(int)$f['iditem']] = $f['plato']; }
	if (count($vistos) !== count($ids)) { return $err('Alguno de esos platos no está en la carta de tu local. Usa buscar_plato.'); }

	// destino: seccion existente o nueva (si ya existe con ese nombre se usa esa)
	$destino = null; $nueva = null;
	if (isset($datos['idseccion']) && $datos['idseccion'] !== '' && $datos['idseccion'] !== null) {
		$id = $asisMoverEnteros($datos['idseccion']);
		if ($id) {
			asisQ($bd, 'SELECT idseccion, descripcion, sec_orden FROM seccion WHERE idseccion = ? AND idorg = ? AND idsede = ? AND estado = 0', array($id[0], $o, $sd));
			$r = $bd->fetchAll();
			if ($r) { $destino = $r[0]; }
		}
		if ($destino === null) { return $err('No encontré esa sección en tu local. Usa listar_secciones.'); }
	} else {
		$nueva = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string)(isset($datos['seccion_nueva']) && is_string($datos['seccion_nueva']) ? $datos['seccion_nueva'] : ''))), 'UTF-8');
		if ($nueva === '') { return $err('¿A qué sección los muevo? Usa listar_secciones o dime el nombre de una nueva.'); }
		if (mb_strlen($nueva, 'UTF-8') > 80) { return $err('El nombre de la sección es muy largo (máximo 80 letras).'); }
		asisQ($bd, 'SELECT idseccion, descripcion, sec_orden FROM seccion WHERE idorg = ? AND idsede = ? AND estado = 0 AND TRIM(descripcion) = ?
			ORDER BY idseccion LIMIT 1', array($o, $sd, $nueva));
		$r = $bd->fetchAll();
		if ($r) { $destino = $r[0]; $nueva = null; }
	}

	$mover = array(); $avisos = array(); $origenes = array();
	foreach ($filas as $f) {
		if ($destino !== null && (int)$f['idseccion'] === (int)$destino['idseccion']) { $avisos[] = "{$f['plato']} ya está en {$destino['descripcion']}."; continue; }
		$mover[] = $f['idcarta_lista'];
		$origenes[(int)$f['idseccion']] = $f['seccion'];
	}
	$avisos = array_values(array_unique($avisos));
	if (!$mover) { return $err('Esos platos ya están en esa sección.'); }

	$vista = array(
		array('Platos', implode(', ', array_values(array_unique(array_values($vistos))))),
		array('De', implode(', ', array_values($origenes))),
		array('A', $destino !== null ? $destino['descripcion'] : $nueva . ' (nueva)')
	);
	if ($nueva !== null) { $avisos[] = 'La sección nueva imprime igual que ' . reset($origenes) . '.'; }
	// costos por item (taper) de la seccion de origen: en la de destino no se cobran si no se agregan
	$m2 = implode(',', array_fill(0, count($origenes), '?'));
	asisQ($bd, "SELECT DISTINCT a.descripcion, a.importe FROM conf_print_adicionales a JOIN conf_print cp ON cp.idconf_print = a.idconf_print
		WHERE cp.idorg = ? AND cp.idsede = ? AND a.estado = 0 AND a.nivel = 0 AND a.idseccion IN ($m2)", array_merge(array($o, $sd), array_keys($origenes)));
	foreach ($bd->fetchAll() as $x) {
		$avisos[] = "En la sección de origen se cobra {$x['descripcion']} a S/ {$x['importe']}: en la nueva sección no se cobra hasta que se agregue.";
	}

	$norm = array('iditems' => $ids);
	if ($destino !== null) { $norm['idseccion'] = (int)$destino['idseccion']; } else { $norm['seccion_nueva'] = $nueva; }
	return array(
		'datos' => $norm,
		'plan' => array('mover' => $mover, 'destino' => $destino, 'nueva' => $nueva, 'origen' => (int)key($origenes)),
		'vista_previa' => array('titulo' => 'Mover platos de sección', 'filas' => $vista, 'avisos' => $avisos, 'campos' => (object)array())
	);
};

return array(
	'nombre' => 'mover_platos_seccion',
	'descripcion' => 'Pasa platos de la carta a otra sección, existente o nueva (por ejemplo para cobrarles otro taper: '
		. 'después ofrece poner el costo adicional en la sección nueva). Busca los platos con buscar_plato o '
		. 'listar_platos_seccion. Destino: idseccion de listar_secciones, o el nombre en "seccion_nueva". El plato sigue '
		. 'con su precio y stock; solo cambia de sección.',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'iditems' => array('type' => 'array', 'items' => array('type' => 'integer'), 'description' => 'Platos (iditem) a mover'),
			'idseccion' => array('type' => 'integer', 'description' => 'Sección destino, de listar_secciones'),
			'seccion_nueva' => array('type' => 'string', 'description' => 'Nombre de una sección nueva (solo si no va a una existente)')
		),
		'required' => array('iditems')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'A1');
	},
	'consultas' => array(
		'listar_platos_seccion' => array(
			'descripcion' => 'Platos de una sección de la carta de este local (máximo 100).',
			'esquema' => array('type' => 'object', 'properties' => array('idseccion' => array('type' => 'integer')), 'required' => array('idseccion')),
			'fn' => function ($bd, array $s, array $args) {
				$id = isset($args['idseccion']) ? (int)$args['idseccion'] : 0;
				asisQ($bd, 'SELECT DISTINCT i.iditem, i.descripcion, cl.precio FROM carta_lista cl
					JOIN carta c ON c.idcarta = cl.idcarta AND c.idorg = ? AND c.idsede = ? AND c.estado = 0
					JOIN item i ON i.iditem = cl.iditem
					WHERE cl.idseccion = ? ORDER BY i.descripcion LIMIT 100', array((int)$s['idorg'], (int)$s['idsede'], $id));
				return array_map(function ($f) { return array('iditem' => (int)$f['iditem'], 'descripcion' => $f['descripcion'], 'precio' => $f['precio']); }, $bd->fetchAll());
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
		$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
		$dest = $p['destino'];
		if ($dest === null) {
			// copia impresora y configuracion de la seccion de origen; al final del orden (como op 204)
			asisQ($bd, 'SELECT COALESCE(MAX(sec_orden), 0) + 1 FROM seccion WHERE idorg = ? AND idsede = ?', array($o, $sd));
			$orden = (int)$bd->fetchColumn();
			asisQ($bd, 'INSERT INTO seccion (idorg, idsede, descripcion, imprimir, idimpresora, sec_orden, ver_stock_cero, img, is_visible_cliente,
					idimpresora_otro, idimpresoras)
				SELECT idorg, idsede, ?, imprimir, idimpresora, ?, ver_stock_cero, img, is_visible_cliente, idimpresora_otro, idimpresoras
				FROM seccion WHERE idseccion = ? AND idorg = ? AND idsede = ?', array($p['nueva'], $orden, $p['origen'], $o, $sd));
			$dest = array('idseccion' => (int)$bd->lastInsertId(), 'descripcion' => $p['nueva'], 'sec_orden' => $orden);
		}
		$marcas = implode(',', array_fill(0, count($p['mover']), '?'));
		asisQ($bd, "SET @stk_ctx_tipo = 'AJUSTE', @stk_ctx_idusuario = ?", array((int)$s['idusuario']));
		try {
			asisQ($bd, "UPDATE carta_lista SET idseccion = ?, sec_orden = ? WHERE idcarta_lista IN ($marcas)",
				array_merge(array((int)$dest['idseccion'], (int)$dest['sec_orden']), $p['mover']));
		} finally {
			asisQ($bd, 'SET @stk_ctx_tipo = NULL, @stk_ctx_idusuario = NULL');
		}
		return array('texto' => "Listo. Los platos ya están en {$dest['descripcion']}.", 'refrescar' => 'carta');
	}
);
