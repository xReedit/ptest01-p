<?php
// Asistente IA - accion agregar_producto_almacen: carga un producto a un almacen del local con su stock inicial.
// Producto nuevo: como la pantalla Productos de almacen (app/page/x-producto-almacen/x-producto-almacen-main.html:
// precio = total del lote, precio_unitario = costo) y familia nueva como log_compras.php producto-crear (id por trigger setid).
// El stock entra por un ingreso de almacen como log.php op 1806 (almacen_ie + almacen_ie_detalle): el trigger
// stock_insert_almacen_i suma producto_stock y kardex_ingreso_almacen escribe el kardex.
// Producto existente (mismo nombre activo en la sede, como log_compras.php): no se crea otro ni se modifica; solo suma stock.
// Contrato: plan del asistente, "Contrato de una accion".

// numero entero positivo (12 o "12"); null si no
$apaEntero = function ($v) {
	if (is_int($v)) { return $v > 0 ? $v : null; }
	if (is_string($v) && preg_match('/^\s*[1-9]\d{0,9}\s*$/', $v)) { return (int)trim($v); }
	return null;
};
// texto del usuario: sin espacios al borde ni dobles, en mayusculas (como guarda la pantalla)
$apaTexto = function ($v) {
	if (!is_string($v) && !is_int($v) && !is_float($v)) { return ''; }
	return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string)$v)), 'UTF-8');
};
// cantidad/stock para mostrar y guardar: 24 -> "24", 2.5 -> "2.5", "24.00000" -> "24"
$apaCant = function ($n, int $dec = 3) {
	$t = rtrim(rtrim(number_format((float)$n, $dec, '.', ''), '0'), '.');
	return $t === '' || $t === '-0' ? '0' : $t;
};
$apaSoles = function ($v) {
	return is_numeric($v) ? 'S/ ' . number_format((float)$v, 2, '.', '') : (string)$v;
};
$apaPresente = function (array $d, string $k) {
	return isset($d[$k]) && $d[$k] !== '' && $d[$k] !== null;
};

// Valida y arma todo. Devuelve {errores} o {datos (normalizados), plan (para ejecutar), vista_previa}.
$apaArmar = function ($bd, array $s, array $datos) use ($apaEntero, $apaTexto, $apaCant, $apaSoles, $apaPresente) {
	$err = function ($m) { return array('errores' => array($m)); };
	$o = (int)$s['idorg']; $sd = (int)$s['idsede'];

	$nombre = $apaTexto(isset($datos['nombre']) ? $datos['nombre'] : '');
	if ($nombre === '') { return $err('Falta el nombre del producto.'); }
	if (mb_strlen($nombre, 'UTF-8') > 150) { return $err('El nombre es muy largo (máximo 150 letras).'); }

	// almacen activo de esta sede
	if (!$apaPresente($datos, 'idalmacen')) { return $err('¿En qué almacén? Usa listar_almacenes.'); }
	$almacen = null;
	$id = $apaEntero($datos['idalmacen']);
	if ($id !== null) {
		asisQ($bd, 'SELECT idalmacen, descripcion, bodega FROM almacen WHERE idalmacen = ? AND idorg = ? AND idsede = ? AND estado = 0',
			array($id, $o, $sd));
		$r = $bd->fetchAll();
		if ($r) { $almacen = array('idalmacen' => (int)$r[0]['idalmacen'], 'descripcion' => $r[0]['descripcion'], 'bodega' => (int)$r[0]['bodega'] === 1); }
	}
	if ($almacen === null) { return $err('No encontré ese almacén en tu local.'); }

	// cantidad > 0, hasta 3 decimales (kilos, litros); entra en almacen_ie_detalle.cantidad varchar(10)
	$n = asisNum(isset($datos['cantidad']) ? $datos['cantidad'] : null);
	$n = $n === null ? null : round($n, 3);
	if ($n === null || $n <= 0) { return $err('La cantidad debe ser mayor a cero.'); }
	if ($n >= 1000000) { return $err('La cantidad es muy grande.'); }
	$cantidad = $apaCant($n);

	// producto existente: el que mando la IA (de esta sede) o el del mismo nombre (como log_compras.php producto-crear)
	$prod = null;
	$selProd = 'SELECT p.idproducto, p.descripcion, p.precio_venta, IFNULL(pf.descripcion, \'\') AS familia FROM producto p
		LEFT JOIN producto_familia pf ON pf.idproducto_familia = p.idproducto_familia
		WHERE p.idorg = ? AND p.idsede = ? AND p.estado = 0 AND ';
	if ($apaPresente($datos, 'idproducto')) {
		$idp = $apaEntero($datos['idproducto']);
		if ($idp !== null) {
			asisQ($bd, $selProd . 'p.idproducto = ?', array($o, $sd, $idp));
			$r = $bd->fetchAll();
			if ($r) { $prod = $r[0]; }
		}
		if ($prod === null) { return $err('No encontré ese producto en tu local.'); }
	} else {
		asisQ($bd, $selProd . 'UPPER(p.descripcion) = ? ORDER BY p.idproducto LIMIT 1', array($o, $sd, $nombre));
		$r = $bd->fetchAll();
		if ($r) { $prod = $r[0]; }
	}

	$avisos = array();
	if ($prod !== null) {
		// modo existente: costo, precio y familia se ignoran
		$idproducto = (int)$prod['idproducto'];
		asisQ($bd, 'SELECT idproducto_stock, stock, estado FROM producto_stock WHERE idproducto = ? AND idalmacen = ?',
			array($idproducto, $almacen['idalmacen']));
		$r = $bd->fetchAll();
		$ps = $r ? array('idproducto_stock' => (int)$r[0]['idproducto_stock'], 'activo' => (int)$r[0]['estado'] === 0, 'stock' => $r[0]['stock']) : null;
		$stockActual = ($ps !== null && $ps['activo']) ? $apaCant($ps['stock'], 5) : '0';
		$avisos[] = "Ya existía; se agregan $cantidad al almacén {$almacen['descripcion']} (stock actual: $stockActual).";
		if ($almacen['bodega']) { $avisos[] = 'También aparecerá en la carta para vender.'; }

		$filas = array(
			array('Producto', $prod['descripcion']),
			array('Almacén', $almacen['descripcion']),
			array('Cantidad', $cantidad),
			array('Costo', 'Sin cambios'),
			array('Precio de venta', $apaSoles($prod['precio_venta']) . ' (sin cambios)'),
			array('Familia', $prod['familia'])
		);
		return array(
			'datos' => array('nombre' => $prod['descripcion'], 'idproducto' => $idproducto, 'idalmacen' => $almacen['idalmacen'], 'cantidad' => $cantidad),
			'plan' => array('almacen' => $almacen, 'cantidad' => $cantidad, 'idproducto' => $idproducto, 'nombre' => $prod['descripcion'], 'ps' => $ps),
			'vista_previa' => array('titulo' => 'Agregar producto al almacén', 'filas' => $filas, 'avisos' => $avisos, 'campos' => (object)array())
		);
	}

	// producto nuevo: costo y precio de venta obligatorios
	$costo = asisNum(isset($datos['costo_unitario']) ? $datos['costo_unitario'] : null);
	if ($costo === null) { return $err('Falta el costo por unidad.'); }
	$costo = round($costo, 2);
	$total = round($costo * $n, 2);
	// producto.precio es varchar(10)
	if ($costo >= 1000000 || $total >= 10000000) { return $err('El costo no es válido.'); }

	$precioVenta = asisNum(isset($datos['precio_venta']) ? $datos['precio_venta'] : null);
	if ($precioVenta === null) { return $err('Falta el precio de venta.'); }
	if ($precioVenta >= 1000000) { return $err('El precio de venta no es válido.'); }

	$stockMinimo = '0';
	if ($apaPresente($datos, 'stock_minimo')) {
		$m = asisNum($datos['stock_minimo']);
		if ($m === null || $m >= 1000000) { return $err('El stock mínimo no es válido.'); }
		$stockMinimo = $apaCant($m);
	}

	// familia: idproducto_familia de esta sede, o familia_nueva (si ya existe con ese nombre, se usa la existente)
	$familia = null; $famNueva = null;
	if ($apaPresente($datos, 'idproducto_familia')) {
		$idf = is_string($datos['idproducto_familia']) || is_int($datos['idproducto_familia']) ? trim((string)$datos['idproducto_familia']) : '';
		if ($idf !== '' && strlen($idf) <= 10) {
			asisQ($bd, 'SELECT idproducto_familia, descripcion FROM producto_familia WHERE idproducto_familia = ? AND idorg = ? AND idsede = ? AND estado = 0',
				array($idf, $o, $sd));
			$r = $bd->fetchAll();
			if ($r) { $familia = $r[0]; }
		}
		if ($familia === null) { return $err('No encontré esa familia en tu local.'); }
	} else {
		$famNueva = $apaTexto(isset($datos['familia_nueva']) ? $datos['familia_nueva'] : '');
		if ($famNueva === '') { return $err('¿De qué familia es? Usa listar_familias o dime el nombre de una nueva.'); }
		if (mb_strlen($famNueva, 'UTF-8') > 80) { return $err('El nombre de la familia es muy largo (máximo 80 letras).'); }
		asisQ($bd, 'SELECT idproducto_familia, descripcion FROM producto_familia WHERE idorg = ? AND idsede = ? AND estado = 0 AND UPPER(TRIM(descripcion)) = ?
			ORDER BY idproducto_familia LIMIT 1', array($o, $sd, $famNueva));
		$r = $bd->fetchAll();
		if ($r) { $familia = $r[0]; $famNueva = null; }
	}

	if ($almacen['bodega']) { $avisos[] = 'También aparecerá en la carta para vender.'; }
	if ($almacen['bodega'] && $precioVenta == 0) { $avisos[] = 'Precio de venta S/ 0.00: en la carta saldrá gratis.'; }

	$costoTxt = number_format($costo, 2, '.', '');
	$precioTxt = number_format($precioVenta, 2, '.', '');
	$norm = array('nombre' => $nombre, 'idalmacen' => $almacen['idalmacen'], 'cantidad' => $cantidad,
		'costo_unitario' => $costoTxt, 'precio_venta' => $precioTxt, 'stock_minimo' => $stockMinimo);
	if ($familia !== null) { $norm['idproducto_familia'] = $familia['idproducto_familia']; } else { $norm['familia_nueva'] = $famNueva; }

	$filas = array(
		array('Producto', $nombre),
		array('Almacén', $almacen['descripcion']),
		array('Cantidad', $cantidad),
		array('Costo', 'S/ ' . $costoTxt . ' c/u'),
		array('Precio de venta', 'S/ ' . $precioTxt),
		array('Familia', $familia !== null ? $familia['descripcion'] : $famNueva . ' (nueva)')
	);
	if ($stockMinimo !== '0') { $filas[] = array('Stock mínimo', $stockMinimo); }

	return array(
		'datos' => $norm,
		'plan' => array('almacen' => $almacen, 'cantidad' => $cantidad, 'idproducto' => null, 'nombre' => $nombre, 'ps' => null,
			'costo' => $costoTxt, 'total' => number_format($total, 2, '.', ''), 'precio_venta' => $precioTxt, 'stock_minimo' => $stockMinimo,
			'idproducto_familia' => $familia !== null ? $familia['idproducto_familia'] : null, 'familia_nueva' => $famNueva),
		'vista_previa' => array('titulo' => 'Agregar producto al almacén', 'filas' => $filas, 'avisos' => $avisos, 'campos' => (object)array())
	);
};

// familia nueva como log_compras.php producto-crear: el trigger setid pone el id ('f' + correlativo); se lee por nombre
$apaCrearFamilia = function ($bd, array $s, string $descripcion) {
	$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
	asisQ($bd, "INSERT INTO producto_familia (idproducto_familia, idorg, idsede, descripcion, estado, img) VALUES ('0', ?, ?, ?, 0, '')",
		array($o, $sd, $descripcion));
	asisQ($bd, 'SELECT idproducto_familia FROM producto_familia WHERE idorg = ? AND idsede = ? AND estado = 0 AND descripcion = ?
		ORDER BY idproducto_familia DESC LIMIT 1', array($o, $sd, $descripcion));
	$r = $bd->fetchAll();
	if (!$r) { throw new Exception('asistente agregar_producto_almacen: familia creada sin id'); }
	return $r[0]['idproducto_familia'];
};

// ingreso de almacen como log.php op 1806 (tipo 1 = entrada). Motivo (tabla global): AJUSTE INVENTARIO para que la
// carga inicial no salga como compra en los reportes; si no existe, el primer motivo de entrada activo
$apaIngreso = function ($bd, array $s, int $idalmacen, int $idproducto, string $cantidad) {
	asisQ($bd, "SELECT idalmacen_motivo_es FROM almacen_motivo_es WHERE tipo = 1 AND estado = 0
		ORDER BY (TRIM(motivo) = 'AJUSTE INVENTARIO') DESC, idalmacen_motivo_es LIMIT 1");
	$r = $bd->fetchAll();
	if (!$r) { throw new Exception('asistente agregar_producto_almacen: no hay almacen_motivo_es tipo 1 activo'); }
	asisQ($bd, "INSERT INTO almacen_ie (idorg, idsede, idusuario, idalmacen, tipo, fecha, idproducto_motivo_es, motivo, fecha_hora, hora)
		VALUES (?, ?, ?, ?, '1', DATE_FORMAT(NOW(), '%d/%m/%Y'), ?, 'Carga inicial (asistente)', NOW(), DATE_FORMAT(NOW(), '%H:%i:%s'))",
		array((int)$s['idorg'], (int)$s['idsede'], (int)$s['idusuario'], $idalmacen, (int)$r[0]['idalmacen_motivo_es']));
	$idie = (int)$bd->lastInsertId();
	asisQ($bd, 'INSERT INTO almacen_ie_detalle (idalmacen_ie, idp, procede, cantidad) VALUES (?, ?, 0, ?)',
		array($idie, (string)$idproducto, $cantidad));
};

return array(
	'nombre' => 'agregar_producto_almacen',
	'descripcion' => 'Carga un producto a un almacén de este local con su cantidad inicial (por ejemplo 24 Inca Kola al almacén '
		. 'principal). Pide el nombre, el almacén (usa listar_almacenes; si hay uno solo úsalo) y la cantidad. Antes usa '
		. 'buscar_producto: si el producto ya existe manda su idproducto y solo se suma la cantidad (no pidas costo ni precio). '
		. 'Si es nuevo pide el costo por unidad, el precio de venta y la familia (usa listar_familias; si es una familia que no '
		. 'existe, mándala en "familia_nueva"). El stock mínimo es opcional. Si el almacén es bodega, el producto también se vende en la carta.',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'nombre' => array('type' => 'string', 'description' => 'Nombre del producto, por ejemplo Inca Kola 500ml'),
			'idalmacen' => array('type' => 'integer', 'description' => 'De listar_almacenes'),
			'cantidad' => array('type' => array('string', 'number'), 'description' => 'Cantidad que entra al almacén (mayor a cero)'),
			'costo_unitario' => array('type' => array('string', 'number'), 'description' => 'Costo por unidad en soles. Solo para producto nuevo'),
			'precio_venta' => array('type' => array('string', 'number'), 'description' => 'Precio de venta en soles. Solo para producto nuevo'),
			'idproducto_familia' => array('type' => 'string', 'description' => 'De listar_familias. Solo para producto nuevo'),
			'familia_nueva' => array('type' => 'string', 'description' => 'Nombre de una familia nueva (solo si no es una existente)'),
			'stock_minimo' => array('type' => array('string', 'number'), 'description' => 'Opcional'),
			'idproducto' => array('type' => 'integer', 'description' => 'De buscar_producto, si el producto ya existe')
		),
		'required' => array('nombre', 'idalmacen', 'cantidad')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'B5');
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
		'listar_familias' => array(
			'descripcion' => 'Familias de productos de este local (Bebidas, Abarrotes...).',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) {
				asisQ($bd, 'SELECT idproducto_familia, descripcion FROM producto_familia WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY descripcion',
					array((int)$s['idorg'], (int)$s['idsede']));
				$r = array();
				foreach ($bd->fetchAll() as $f) { $r[] = array('idproducto_familia' => $f['idproducto_familia'], 'descripcion' => $f['descripcion']); }
				return $r;
			}
		),
		'buscar_producto' => array(
			'descripcion' => 'Busca productos de almacén de este local por nombre (máximo 10) con su stock en cada almacén.',
			'esquema' => array('type' => 'object', 'properties' => array('texto' => array('type' => 'string')), 'required' => array('texto')),
			'fn' => function ($bd, array $s, array $args) {
				$t = trim((string)(isset($args['texto']) && is_string($args['texto']) ? $args['texto'] : ''));
				if ($t === '') { return array(); }
				$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
				$like = '%' . addcslashes(mb_substr($t, 0, 80, 'UTF-8'), '%_\\') . '%';
				asisQ($bd, 'SELECT idproducto, descripcion, precio_venta FROM producto WHERE idorg = ? AND idsede = ? AND estado = 0 AND descripcion LIKE ?
					ORDER BY descripcion LIMIT 10', array($o, $sd, $like));
				$prods = $bd->fetchAll();
				if (!$prods) { return array(); }
				$ids = array_map(function ($p) { return (int)$p['idproducto']; }, $prods);
				asisQ($bd, 'SELECT ps.idproducto, ps.idalmacen, ps.stock FROM producto_stock ps
					JOIN almacen a ON a.idalmacen = ps.idalmacen AND a.idorg = ? AND a.idsede = ? AND a.estado = 0
					WHERE ps.estado = 0 AND ps.idproducto IN (' . implode(',', array_fill(0, count($ids), '?')) . ')
					ORDER BY ps.idproducto, ps.idalmacen', array_merge(array($o, $sd), $ids));
				$stock = array();
				foreach ($bd->fetchAll() as $x) {
					$stock[(int)$x['idproducto']][] = array('idalmacen' => (int)$x['idalmacen'], 'stock' => (float)$x['stock']);
				}
				$r = array();
				foreach ($prods as $p) {
					$id = (int)$p['idproducto'];
					$r[] = array('idproducto' => $id, 'descripcion' => $p['descripcion'], 'precio_venta' => $p['precio_venta'],
						'stock_por_almacen' => isset($stock[$id]) ? $stock[$id] : array());
				}
				return $r;
			}
		)
	),
	'validar' => function ($bd, array $s, array $datos) use ($apaArmar) {
		$r = $apaArmar($bd, $s, $datos);
		if (isset($r['errores'])) { return array('errores' => $r['errores']); }
		return array('datos' => $r['datos'], 'vista_previa' => $r['vista_previa']);
	},
	'ejecutar' => function ($bd, array $s, array $datos, array $extra) use ($apaArmar, $apaCrearFamilia, $apaIngreso) {
		$r = $apaArmar($bd, $s, $datos);
		if (isset($r['errores'])) { throw new AsisError($r['errores'][0]); }
		$p = $r['plan'];
		$idalmacen = $p['almacen']['idalmacen'];

		$idproducto = $p['idproducto'];
		if ($idproducto === null) {
			$idfam = $p['idproducto_familia'] !== null ? $p['idproducto_familia'] : $apaCrearFamilia($bd, $s, $p['familia_nueva']);
			// precio = total del lote y precio_unitario = costo, como la pantalla de productos de almacen
			asisQ($bd, "INSERT INTO producto (idorg, idsede, descripcion, codigo_barra, precio, precio_unitario, precio_venta,
					idproducto_familia, stock_minimo, img) VALUES (?, ?, ?, '', ?, ?, ?, ?, ?, '')",
				array((int)$s['idorg'], (int)$s['idsede'], $p['nombre'], $p['total'], $p['costo'], $p['precio_venta'], $idfam, $p['stock_minimo']));
			$idproducto = (int)$bd->lastInsertId();
		}

		// fila de stock en 0 (el ingreso la sube). Indice unico (idproducto, idalmacen): si se habia quitado del
		// almacen (estado=1, log.php op 1802) se reactiva desde cero
		if ($p['ps'] === null) {
			asisQ($bd, 'INSERT INTO producto_stock (idproducto, idalmacen, stock) VALUES (?, ?, 0)', array($idproducto, $idalmacen));
		} elseif (!$p['ps']['activo']) {
			asisQ($bd, 'UPDATE producto_stock SET estado = 0, stock = 0 WHERE idproducto_stock = ?', array($p['ps']['idproducto_stock']));
		}

		$apaIngreso($bd, $s, $idalmacen, $idproducto, $p['cantidad']);

		return array('texto' => "Listo. {$p['cantidad']} {$p['nombre']} entraron al {$p['almacen']['descripcion']}.",
			'refrescar' => $p['almacen']['bodega'] ? 'carta' : 'almacen');
	}
);
