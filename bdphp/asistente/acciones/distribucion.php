<?php
// Asistente IA - accion distribucion: pasa stock de productos de un almacen a otro DEL MISMO LOCAL, como Distribucion
// (app/page/x-distribuicion.html guardarDistribuicionNew -> log_009.php op 4 -> procedure_guardar_distribuicion).
// Se llama al MISMO procedimiento (mismas filas: distribuicion, distribuicion_detalle, producto_stock; sin kardex: el
// historial del producto lee estas tablas), pero con los datos atados (la pantalla pega el JSON al SQL) y dentro de la
// transaccion del asistente (la pantalla no usa transaccion). Mas estricto que la pantalla: el servidor no deja el
// stock en negativo ni origen = destino. distribuicion_detalle.cantidad es char(5): la cantidad cabe en 5 caracteres.
// A otro local (is_to_sede=1, el otro local recibe en Recibir Distribucion) queda para la pantalla.
require_once __DIR__ . '/../_receta.php'; // recStockAsegurar, recNum

defined('DIS_MAX_LINEAS') || define('DIS_MAX_LINEAS', 30);

$disAlmacen = function ($bd, array $s, $id) {
	if (!(is_int($id) || (is_string($id) && ctype_digit(trim($id)))) || (int)$id <= 0) { return null; }
	asisQ($bd, 'SELECT idalmacen, descripcion FROM almacen WHERE idalmacen = ? AND idorg = ? AND idsede = ? AND estado = 0',
		array((int)$id, (int)$s['idorg'], (int)$s['idsede']));
	$r = $bd->fetchAll();
	return $r ? $r[0] : null;
};
// cantidad que entra en char(5) sin cortarse: 2 decimales, si no cabe 1, si no entero
$disCantidad = function (float $n) {
	foreach (array(2, 1, 0) as $d) { $t = recNum(round($n, $d), $d); if (strlen($t) <= 5) { return $t; } }
	return null;
};

$armar = function ($bd, array $s, array $datos) use ($disAlmacen, $disCantidad) {
	$err = function ($m) { return array('errores' => array($m)); };
	$de = $disAlmacen($bd, $s, isset($datos['idalmacen_de']) ? $datos['idalmacen_de'] : null);
	if ($de === null) { return $err('¿De qué almacén sale? Usa listar_almacenes.'); }
	$a = $disAlmacen($bd, $s, isset($datos['idalmacen_a']) ? $datos['idalmacen_a'] : null);
	if ($a === null) { return $err('¿A qué almacén va? Usa listar_almacenes (si es a otro local, se hace en la pantalla Distribucion).'); }
	if ((int)$de['idalmacen'] === (int)$a['idalmacen']) { return $err('El almacén de salida y el de llegada son el mismo.'); }
	$lineas = isset($datos['productos']) && is_array($datos['productos']) ? array_values($datos['productos']) : array();
	if (!$lineas) { return $err('¿Qué productos y cuánto de cada uno? Usa buscar_stock_almacen.'); }
	if (count($lineas) > DIS_MAX_LINEAS) { return $err('Son muchos productos: máximo ' . DIS_MAX_LINEAS . ' por distribución.'); }
	$detalle = '';
	if (isset($datos['detalle']) && $datos['detalle'] !== null) {
		$detalle = is_string($datos['detalle']) ? trim(preg_replace('/\s+/u', ' ', $datos['detalle'])) : '';
		if (asisTextoSeguro($detalle) === null || mb_strlen($detalle, 'UTF-8') > 200) { return $err('El detalle: máximo 200 letras y sin los signos < > " `.'); }
	}

	$items = array(); $filas = array(array('Sale de', $de['descripcion']), array('Llega a', $a['descripcion']));
	$avisos = array(); $vistos = array();
	foreach ($lineas as $i => $l) {
		$n = $i + 1;
		$idps = is_array($l) && isset($l['idproducto_stock']) ? $l['idproducto_stock'] : null;
		if (!(is_int($idps) || (is_string($idps) && ctype_digit(trim($idps))))) { return $err("Producto $n: falta idproducto_stock (de buscar_stock_almacen)."); }
		// el producto tiene que estar activo en el almacen de salida (el procedimiento lo descuenta por idproducto_stock + almacen)
		asisQ($bd, "SELECT ps.idproducto_stock, ps.idproducto, ps.stock + 0 AS stock, p.descripcion, IFNULL(pf.descripcion, '') AS familia,
				IFNULL(p.precio_unitario, 0) + 0 AS costo, IFNULL(u.abreviatura, 'UND') AS und
			FROM producto_stock ps JOIN producto p ON p.idproducto = ps.idproducto
			LEFT JOIN producto_familia pf ON pf.idproducto_familia = p.idproducto_familia AND pf.idsede = p.idsede
			LEFT JOIN unidad_medida u ON u.idunidad_medida = p.idunidad_kardex
			WHERE ps.idproducto_stock = ? AND ps.idalmacen = ? AND ps.estado = 0 AND p.idorg = ? AND p.idsede = ? AND p.estado = 0",
			array((int)$idps, (int)$de['idalmacen'], (int)$s['idorg'], (int)$s['idsede']));
		$r = $bd->fetchAll();
		if (!$r) { return $err("Producto $n: no está en {$de['descripcion']}. Usa buscar_stock_almacen."); }
		$p = $r[0];
		if (isset($vistos[$p['idproducto_stock']])) { return $err("{$p['descripcion']} está dos veces: júntalo en una sola línea."); }
		$vistos[$p['idproducto_stock']] = true;
		$cant = asisNum(isset($l['cantidad']) ? $l['cantidad'] : null);
		if ($cant === null || $cant <= 0) { return $err("{$p['descripcion']}: la cantidad debe ser mayor a cero."); }
		$txt = $disCantidad($cant);
		if ($txt === null || (float)$txt <= 0) { return $err("{$p['descripcion']}: la cantidad es muy grande (máximo 99999)."); }
		if ((float)$txt > (float)$p['stock'] + 0.000001) {
			return $err("{$p['descripcion']}: en {$de['descripcion']} solo hay " . recNum((float)$p['stock'], 3) . " {$p['und']}. No se puede pasar $txt.");
		}
		$items[] = array('cantidad' => $txt, 'idproducto_stock' => (int)$p['idproducto_stock'], 'idproducto' => (int)$p['idproducto'],
			// la pantalla guarda "Familia | Producto" (Recibir e imprimir lo separan por |); sin comillas: el procedimiento arma el INSERT con el texto
			'descripcion' => str_replace(array('"', '\\'), '', ($p['familia'] !== '' ? $p['familia'] : 'SIN FAMILIA') . ' | ' . $p['descripcion']),
			'costo' => recNum(round((float)$p['costo'] * (float)$txt, 2), 2));
		$filas[] = array($p['descripcion'], "$txt {$p['und']} (en {$de['descripcion']} quedan " . recNum((float)$p['stock'] - (float)$txt, 3) . ')');
		if ((float)$txt !== (float)$cant) { $avisos[] = "{$p['descripcion']}: se pasa $txt (la cantidad se guarda con máximo 5 cifras)"; }
	}
	if ($detalle !== '') { $filas[] = array('Detalle', $detalle); }
	$norm = array('idalmacen_de' => (int)$de['idalmacen'], 'idalmacen_a' => (int)$a['idalmacen'],
		'productos' => array_map(function ($x) { return array('idproducto_stock' => $x['idproducto_stock'], 'cantidad' => $x['cantidad']); }, $items));
	if ($detalle !== '') { $norm['detalle'] = $detalle; }
	return array('datos' => $norm, 'plan' => array('de' => $de, 'a' => $a, 'items' => $items, 'detalle' => $detalle),
		'vista_previa' => array('titulo' => 'Pasar productos entre almacenes', 'filas' => $filas, 'avisos' => $avisos, 'campos' => (object)array()));
};

return array(
	'nombre' => 'distribucion',
	'descripcion' => 'Pasa productos de un almacén a otro de ESTE local (Distribucion): sale del almacén de origen y entra al de '
		. 'destino en el momento. Pide de qué almacén a cuál (listar_almacenes) y qué productos con cuánto (buscar_stock_almacen '
		. 'en el almacén de origen: da idproducto_stock y el stock). La cantidad va en la unidad del producto y no puede pasar el '
		. 'stock. Hasta 30 productos por tarjeta. A otro local no: eso se hace en la pantalla Distribucion y el otro local lo recibe '
		. 'en Recibir Distribucion. Porciones no se distribuyen.',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'idalmacen_de' => array('type' => 'integer', 'description' => 'almacén de donde sale (listar_almacenes)'),
			'idalmacen_a' => array('type' => 'integer', 'description' => 'almacén a donde llega, del mismo local'),
			'productos' => array('type' => 'array', 'items' => array('type' => 'object', 'properties' => array(
				'idproducto_stock' => array('type' => 'integer', 'description' => 'de buscar_stock_almacen en el almacén de origen'),
				'cantidad' => array('type' => 'number')), 'required' => array('idproducto_stock', 'cantidad'))),
			'detalle' => array('type' => 'string', 'description' => 'opcional, por ejemplo "para el fin de semana"')
		),
		'required' => array('idalmacen_de', 'idalmacen_a', 'productos')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'B2');
	},
	'consultas' => array(
		// copia exacta de agregar_producto_almacen.php (una consulta repetida entre acciones debe ser la misma)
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
		'buscar_stock_almacen' => array(
			'descripcion' => 'Productos de un almacén con su stock (por nombre; vacío = los primeros 40).',
			'esquema' => array('type' => 'object', 'properties' => array('idalmacen' => array('type' => 'integer'), 'texto' => array('type' => 'string')),
				'required' => array('idalmacen')),
			'fn' => function ($bd, array $s, array $args) {
				$t = isset($args['texto']) && is_string($args['texto']) ? trim($args['texto']) : '';
				asisQ($bd, "SELECT ps.idproducto_stock, p.descripcion, ps.stock + 0 AS stock, IFNULL(u.abreviatura, 'UND') AS und
					FROM producto_stock ps JOIN producto p ON p.idproducto = ps.idproducto
					JOIN almacen a ON a.idalmacen = ps.idalmacen AND a.idorg = ? AND a.idsede = ? AND a.estado = 0
					LEFT JOIN unidad_medida u ON u.idunidad_medida = p.idunidad_kardex
					WHERE ps.idalmacen = ? AND ps.estado = 0 AND p.estado = 0 AND p.descripcion LIKE ?
					ORDER BY p.descripcion LIMIT 40",
					array((int)$s['idorg'], (int)$s['idsede'], isset($args['idalmacen']) ? (int)$args['idalmacen'] : 0, '%' . addcslashes($t, '%_\\') . '%'));
				return array_map(function ($f) {
					return array('idproducto_stock' => (int)$f['idproducto_stock'], 'nombre' => $f['descripcion'], 'stock' => (float)$f['stock'], 'unidad' => $f['und']);
				}, $bd->fetchAll());
			}
		)
	),
	'validar' => function ($bd, array $s, array $datos) use ($armar) {
		$r = $armar($bd, $s, $datos);
		if (isset($r['errores'])) { return array('errores' => $r['errores']); }
		return array('datos' => $r['datos'], 'vista_previa' => $r['vista_previa']);
	},
	'ejecutar' => function ($bd, array $s, array $datos, array $extra) use ($armar) {
		// bloquea el stock de salida: dos distribuciones a la vez no lo dejan en negativo
		foreach ((isset($datos['productos']) && is_array($datos['productos']) ? $datos['productos'] : array()) as $l) {
			asisQ($bd, 'SELECT stock FROM producto_stock WHERE idproducto_stock = ? FOR UPDATE', array(isset($l['idproducto_stock']) ? (int)$l['idproducto_stock'] : 0));
			$bd->fetchAll();
		}
		$r = $armar($bd, $s, $datos);
		if (isset($r['errores'])) { throw new AsisError($r['errores'][0]); }
		$p = $r['plan'];
		// el destino inactivo se reactiva en 0 (el procedimiento sumaria sobre una fila que no se ve)
		foreach ($p['items'] as $x) { recStockAsegurar($bd, $x['idproducto'], (int)$p['a']['idalmacen']); }
		$obj = array('list' => $p['items'], 'detalle' => $p['detalle'], 'idalmacen_de' => (int)$p['de']['idalmacen'], 'is_to_sede' => 0,
			'idalmacen_a' => (int)$p['a']['idalmacen'], 'idsede_a' => (int)$s['idsede']);
		$f = asisCall($bd, 'CALL procedure_guardar_distribuicion(?, ?, ?)', array((int)$s['idsede'], (int)$s['idusuario'], json_encode($obj, JSON_UNESCAPED_UNICODE)));
		$n = count($p['items']);
		return array('texto' => "Listo. Se pasaron $n producto" . ($n === 1 ? '' : 's') . " de {$p['de']['descripcion']} a {$p['a']['descripcion']}"
			. ($f ? ' (distribución #' . (int)reset($f[0]) . ')' : '') . '. El stock de los dos almacenes ya está actualizado.', 'refrescar' => 'almacen');
	}
);
