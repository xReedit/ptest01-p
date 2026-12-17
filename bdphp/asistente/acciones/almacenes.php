<?php
// Asistente IA - accion almacenes: agrega un almacén o cambia sus casillas, como Configuraciones > ALMACENES
// (x-configuraciones.html: xAddAlmacen -> ManejoBD_IUD tb=almacen; casillas -> log.php op 1605).
// Contrato: plan del asistente, "Contrato de una accion".
// ponytail: la pantalla no renombra ni borra almacenes, y la carga por Excel queda en pantalla.

// nombre para la IA => columna y etiqueta (casillas 0/1; lista fija)
$almCasillas = array(
	'bodega'             => array('bodega', 'Es bodega'),
	'imprimir_comanda'   => array('imprimir_comanda', 'Imprime en pedido'),
	'solo_venta_interna' => array('solo_venta_interna', 'Venta interna')
);
$almErr = function ($m) { return array('errores' => array($m)); };
$almSiNo = function ($v) { return $v ? 'Sí' : 'No'; };

$almLista = function ($bd, array $s): array {
	asisQ($bd, 'SELECT idalmacen, descripcion, bodega, imprimir_comanda, solo_venta_interna FROM almacen WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY idalmacen',
		array((int)$s['idorg'], (int)$s['idsede']));
	$r = array();
	foreach ($bd->fetchAll() as $f) {
		$r[(int)$f['idalmacen']] = array('idalmacen' => (int)$f['idalmacen'], 'descripcion' => $f['descripcion'], 'bodega' => (int)$f['bodega'] === 1,
			'imprimir_comanda' => (int)$f['imprimir_comanda'] === 1, 'solo_venta_interna' => (int)$f['solo_venta_interna'] === 1);
	}
	return $r;
};

$armar = function ($bd, array $s, array $datos) use ($almCasillas, $almErr, $almSiNo, $almLista) {
	$op = isset($datos['operacion']) && is_string($datos['operacion']) ? $datos['operacion'] : '';
	if (!in_array($op, array('agregar', 'cambiar'), true)) { return $almErr('¿Agregar un almacén o cambiar sus casillas?'); }
	$lista = $almLista($bd, $s);
	$actual = null;
	$norm = array('operacion' => $op);
	if ($op === 'agregar') {
		$des = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', isset($datos['descripcion']) && is_string($datos['descripcion']) ? $datos['descripcion'] : '')), 'UTF-8');
		if ($des === '') { return $almErr('Falta el nombre del almacén (por ejemplo ALMACEN COCINA).'); }
		if (asisTextoSeguro($des) === null) { return $almErr('Nombre del almacén: sin los signos < > " `.'); }
		if (mb_strlen($des, 'UTF-8') > 50) { return $almErr('El nombre es muy largo (máximo 50 letras).'); }
		foreach ($lista as $a) {
			if (mb_strtoupper(trim($a['descripcion']), 'UTF-8') === $des) { return $almErr("Ya existe el almacén $des en tu local."); }
		}
		$norm['descripcion'] = $des;
	} else {
		$id = isset($datos['idalmacen']) && (is_int($datos['idalmacen']) || (is_string($datos['idalmacen']) && ctype_digit($datos['idalmacen']))) ? (int)$datos['idalmacen'] : 0;
		if (!isset($lista[$id])) { return $almErr('No encontré ese almacén en tu local. Usa ver_almacenes.'); }
		$actual = $lista[$id];
		$norm['idalmacen'] = $id;
	}

	$valores = array(); $filas = array(); $avisos = array();
	if ($op === 'agregar') { $filas[] = array('Almacén', $norm['descripcion']); }
	foreach ($almCasillas as $k => $c) {
		$v = array_key_exists($k, $datos) ? $datos[$k] : null;
		if ($v === null) {
			if ($op === 'agregar') { $valores[$c[0]] = 0; $filas[] = array($c[1], 'No'); } // como el select de la pantalla
			continue;
		}
		if (!is_bool($v)) { return $almErr("{$c[1]}: sí o no."); }
		$norm[$k] = $v;
		if ($op === 'agregar') { $valores[$c[0]] = $v ? 1 : 0; $filas[] = array($c[1], $almSiNo($v)); continue; }
		if ($actual[$k] === $v) { continue; }
		$valores[$c[0]] = $v ? 1 : 0;
		$filas[] = array($c[1], $almSiNo($actual[$k]) . ' → ' . $almSiNo($v));
	}
	if ($op === 'cambiar' && count($norm) === 2) { return $almErr('¿Qué casilla quieres cambiar (es bodega, imprime en pedido, venta interna)?'); }
	if ($op === 'cambiar' && !$valores) { return $almErr('Eso ya está así. No hay nada que cambiar.'); }
	if (!empty($valores['bodega'])) { $avisos[] = 'Lo que entra a este almacén también se vende en la carta.'; }
	if (!empty($valores['solo_venta_interna'])) { $avisos[] = 'Sus productos salen en venta rápida solo para el personal autorizado.'; }
	return array(
		'datos' => $norm,
		'plan' => array('id' => $actual === null ? null : $actual['idalmacen'], 'descripcion' => $op === 'agregar' ? $norm['descripcion'] : $actual['descripcion'], 'valores' => $valores),
		'vista_previa' => array('titulo' => $op === 'agregar' ? 'Agregar almacén' : 'Cambiar almacén ' . $actual['descripcion'],
			'filas' => $filas, 'avisos' => $avisos, 'campos' => (object)array())
	);
};

return array(
	'nombre' => 'almacenes',
	'descripcion' => 'Almacenes del local (Configuraciones > ALMACENES). operacion "agregar": nombre y, opcionales, las casillas '
		. 'bodega (lo que entra ahí también se vende en la carta), imprimir_comanda (si el pedido trae solo productos de este '
		. 'almacén, imprime comanda) y solo_venta_interna (sus productos salen en venta rápida solo para personal autorizado). '
		. 'operacion "cambiar": idalmacen de ver_almacenes y solo las casillas que cambian. No renombra ni borra almacenes.',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'operacion' => array('type' => 'string', 'enum' => array('agregar', 'cambiar')),
			'descripcion' => array('type' => 'string', 'description' => 'agregar: nombre del almacén (máximo 50)'),
			'idalmacen' => array('type' => 'integer', 'description' => 'cambiar: de ver_almacenes'),
			'bodega' => array('type' => 'boolean', 'description' => 'Es bodega'),
			'imprimir_comanda' => array('type' => 'boolean', 'description' => 'Imprime en pedido'),
			'solo_venta_interna' => array('type' => 'boolean', 'description' => 'Venta interna')
		),
		'required' => array('operacion')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'C1');
	},
	'consultas' => array(
		'listar_almacenes' => array(
			'descripcion' => 'Almacenes de este local. bodega = true: lo que entra ahí también se vende en la carta.',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) {
				asisQ($bd, 'SELECT idalmacen, descripcion, bodega FROM almacen WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY idalmacen',
					array((int)$s['idorg'], (int)$s['idsede']));
				$r = array();
				foreach ($bd->fetchAll() as $f) {
					$r[] = array('idalmacen' => (int)$f['idalmacen'], 'descripcion' => $f['descripcion'], 'bodega' => (int)$f['bodega'] === 1);
				}
				return $r;
			}
		),
		'ver_almacenes' => array(
			'descripcion' => 'Almacenes de este local con sus casillas: es bodega, imprime en pedido y venta interna.',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) use ($almLista) {
				return array_values($almLista($bd, $s));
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
		$p = $r['plan']; $v = $p['valores'];
		$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
		$fin = ' Recarga la página (F5) para que se aplique.';
		if ($p['id'] === null) {
			// mismas columnas que ManejoBD_IUD tb=almacen; codigo, tipo y permite_negativo por defecto
			asisQ($bd, 'INSERT INTO almacen (idorg, idsede, descripcion, bodega, imprimir_comanda, solo_venta_interna) VALUES (?, ?, ?, ?, ?, ?)',
				array($o, $sd, $p['descripcion'], $v['bodega'], $v['imprimir_comanda'], $v['solo_venta_interna']));
			return array('texto' => "Listo. Se agregó el almacén {$p['descripcion']}." . $fin, 'refrescar' => 'sistema');
		}
		// columnas de la lista fija $almCasillas, nunca de la IA
		$set = implode(', ', array_map(function ($col) { return "$col = ?"; }, array_keys($v)));
		asisQ($bd, "UPDATE almacen SET $set WHERE idalmacen = ? AND idorg = ? AND idsede = ? AND estado = 0", array_merge(array_values($v), array($p['id'], $o, $sd)));
		return array('texto' => "Listo. Se cambió el almacén {$p['descripcion']}." . $fin, 'refrescar' => 'sistema');
	}
);
