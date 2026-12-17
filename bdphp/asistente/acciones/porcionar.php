<?php
// Asistente IA - accion porcionar: convierte unidades de un insumo en porciones (10 POLLO -> 80 OCTAVO).
// Como la pantalla Porcionar: log.php op 16004 (producto_stock.stock -= N) + log_100.php op 2 (porcion.stock += porciones,
// idproducto_de) y una linea en porcion_historial como log_009.php op 10 ('Aumenta', tipo 1). No hay triggers de kardex
// en UPDATE de producto_stock ni de porcion (SHOW TRIGGERS). producto.enlazar no se toca (op 16004 lo pisa con un
// check de la pantalla; aqui no hay check). Helpers en _receta_porcion.php.
require_once __DIR__ . '/../_receta_porcion.php';

$pnArmar = function ($bd, array $s, array $datos) {
	$err = function ($m) { return array('errores' => array($m)); };
	$id = recEntero(isset($datos['idporcion']) ? $datos['idporcion'] : null);
	$por = $id !== null ? recPorcionInfo($bd, $s, $id) : null;
	if ($por === null) { return $err('No encontré esa porción en tu local. Usa listar_porciones.'); }
	if ($por['insumo'] === null || !($por['cpp'] > 0)) { return $err('Esa porción no sale de ningún insumo. Vincúlala primero'); }
	$ins = $por['insumo'];

	$cant = asisNum(isset($datos['cantidad']) ? $datos['cantidad'] : null);
	if ($cant === null || $cant <= 0) { return $err('La cantidad debe ser mayor a cero.'); }
	if (round($cant, 3) != $cant) { return $err('La cantidad puede tener hasta 3 decimales.'); }
	if ($cant >= 100000) { return $err('La cantidad es muy grande.'); }
	// porcion.stock decimal(10,2). Con el "salen" a 4 decimales: 1000 x (1/0.166667) daria 5999.99 en vez de 6000
	$porciones = round($cant * round(1 / $por['cpp'], 4), 2);
	if ($porciones <= 0) { return $err('Con esa cantidad no sale ni una porción.'); }
	$stockPor = round($por['stock'] + $porciones, 2);
	if ($stockPor >= 100000000) { return $err('La cantidad es muy grande.'); }
	$stockIns = round($ins['stock'] - $cant, 5);
	if ($stockIns <= -100000) { return $err('La cantidad es muy grande.'); }

	$und = $ins['nombre'];
	$avisos = array();
	if ($ins['stock'] < $cant) {
		$avisos[] = 'En ' . $ins['almacen'] . ' hay ' . recNum($ins['stock'], 3) . " $und; quedará en " . recNum($stockIns, 3);
	}
	$filas = array(
		array('Porcionar', recNum($cant, 3) . " $und → " . recNum($porciones, 2) . ' ' . $por['nombre']),
		array($und . ' en ' . $ins['almacen'], recNum($ins['stock'], 3) . ' → ' . recNum($stockIns, 3)),
		array('Stock de ' . $por['nombre'], recNum($por['stock'], 2) . ' → ' . recNum($stockPor, 2))
	);
	return array('datos' => array('idporcion' => $por['idporcion'], 'cantidad' => recNum($cant, 3)),
		'plan' => array('por' => $por, 'ins' => $ins, 'cant' => $cant, 'porciones' => $porciones),
		'vista_previa' => array('titulo' => 'Porcionar', 'filas' => $filas, 'avisos' => $avisos, 'campos' => (object)array()));
};

return array(
	'nombre' => 'porcionar',
	'descripcion' => 'Porciona un insumo: descuenta unidades del insumo en su almacén y suma porciones (10 POLLO -> 80 OCTAVO). '
		. 'Pide la porción (usa listar_porciones; debe salir de un insumo, si no, vincúlala con porciones) y cuántas unidades del '
		. 'insumo se porcionan (hasta 3 decimales). Si el almacén no tiene suficiente, igual se hace y queda en negativo (se avisa).',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'idporcion' => array('type' => 'integer', 'description' => 'De listar_porciones'),
			'cantidad' => array('type' => array('number', 'string'), 'description' => 'Unidades del insumo que se porcionan, por ejemplo 10 (pollos)')
		),
		'required' => array('idporcion', 'cantidad')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'B3');
	},
	'consultas' => array(),
	'validar' => function ($bd, array $s, array $datos) use ($pnArmar) {
		$r = $pnArmar($bd, $s, $datos);
		if (isset($r['errores'])) { return array('errores' => $r['errores']); }
		return array('datos' => $r['datos'], 'vista_previa' => $r['vista_previa']);
	},
	'ejecutar' => function ($bd, array $s, array $datos, array $extra) use ($pnArmar) {
		$r = $pnArmar($bd, $s, $datos);
		if (isset($r['errores'])) { throw new AsisError($r['errores'][0]); }
		$p = $r['plan'];
		$sd = (int)$s['idsede'];
		$idpor = $p['por']['idporcion'];
		asisQ($bd, 'UPDATE producto_stock SET stock = stock - ? WHERE idproducto_stock = ?', array($p['cant'], $p['ins']['idproducto_stock']));
		asisQ($bd, 'UPDATE porcion SET stock = stock + ?, idproducto_de = ? WHERE idporcion = ? AND idsede = ?',
			array($p['porciones'], $p['ins']['idproducto'], $idpor, $sd));
		asisQ($bd, 'SELECT stock FROM porcion WHERE idporcion = ?', array($idpor));
		$total = (string)$bd->fetchColumn();
		asisQ($bd, "INSERT INTO porcion_historial (tipo_movimiento, idtipo_movimiento_stock, fecha_date, fecha, hora, cantidad, idusuario, idsede, idporcion, stock_total)
			VALUES ('Aumenta', 1, CURDATE(), CURDATE(), DATE_FORMAT(NOW(), '%h:%i %p'), ?, ?, ?, ?, ?)",
			array(recNum($p['porciones'], 2), (int)$s['idusuario'], $sd, $idpor, $total));
		return array('texto' => 'Listo. ' . recNum($p['cant'], 3) . " {$p['ins']['nombre']} → " . recNum($p['porciones'], 2) . " {$p['por']['nombre']}.",
			'refrescar' => 'almacen');
	}
);
