<?php
	// Opciones (subitems) de varios productos en un solo pedido: el POS las precarga con la carta
	// para que el clic en un producto no espere log.php?op=20051 (internet lento = clic que no responde).
	// Devuelve por iditem la misma estructura que procedure_loadcarta_205_subitem.
	// ponytail: copia del SELECT del SP; si el SP cambia, cambiar aqui tambien.
	require_once __DIR__ . '/SecurityGuard.php';
	SecurityGuard::verificarAcceso();
	header('Content-Type: application/json;charset=utf-8');
	header('Cache-Control: no-cache');
	include "ManejoBD.php";
	$bd = new xManejoBD("restobar");

	$ids = array();
	foreach (explode(',', isset($_POST['iditems']) ? (string)$_POST['iditems'] : '') as $v) {
		$n = (int)$v;
		if ($n > 0) { $ids[$n] = $n; }
	}
	$ids = array_slice(array_values($ids), 0, 300);
	if (!$ids) {
		echo json_encode(array('success' => true, 'datos' => array()));
		exit;
	}

	// combos (migracion 095): igual que procedure_loadcarta_205_subitem, la opcion que es un plato de carta
	// (iditem_ref > 0) sale con iditem_ref (numero: el trigger de venta solo lo lee si es entero), idporcion/idproducto/
	// idsubreceta en 0 (las apps hacen idproducto.toString()) y cantidad = stock del plato. Las demas opciones salen igual.
	// subitems va como texto JSON (no pasa por json_decode/encode de PHP): los numeros llegan como numeros a la app.
	// ponytail: idcarta_combo = primera carta activa; si una sede vende el combo en 2 cartas con conteos distintos, la opción muestra el de la primera (el descuento sí usa la carta real).
	$sql = "SELECT itcd.iditem,
			CAST(CONCAT('[', GROUP_CONCAT(JSON_OBJECT(
				'iditem_subitem_content', ic.iditem_subitem_content,
				'iditem', ic.iditem,
				'des', ic.titulo,
				'subitem_required_select', itcd.subitem_required_select,
				'subitem_cant_select', itcd.subitem_cant_select,
				'subitem_cant_select_ini', itcd.subitem_cant_select,
				'show_cant_item', itcd.show_cant_item,
				'iscontrolable', itcd.controlable,
				'opciones', (
					SELECT CAST(CONCAT('[', GROUP_CONCAT(JSON_MERGE_PATCH(JSON_OBJECT(
						'iditem_subitem', isub.iditem_subitem,
						'des', isub.descripcion,
						'cantidad', IF(isub.idporcion > 0,
							IFNULL((SELECT p1.stock FROM porcion p1 WHERE p1.idporcion = isub.idporcion), 0),
							IF(isub.idproducto > 0 OR isub.idproducto_stock IS NOT NULL,
								IFNULL(IF(isub.idproducto_stock IS NOT NULL,
									(SELECT ps.stock FROM producto_stock ps WHERE ps.idproducto_stock = isub.idproducto_stock),
									(SELECT ps.stock FROM producto_stock ps WHERE ps.idproducto = isub.idproducto ORDER BY ps.idproducto_stock LIMIT 1)), 0),
								isub.cantidad)),
						'precio', isub.precio,
						'idporcion', isub.idporcion,
						'idproducto', IFNULL(isub.idproducto_stock, isub.idproducto),
						'idsubreceta', isub.idsubreceta,
						'cantidad_porcion', isub.cantidad,
						'descuenta', isub.descuenta
					), IF(isub.iditem_ref > 0, JSON_OBJECT(
						'iditem_ref', isub.iditem_ref,
						'idporcion', 0,
						'idproducto', 0,
						'idsubreceta', 0,
						'cantidad', IFNULL(fn_stock_plato(isub.iditem_ref, (SELECT c.idcarta FROM item i0
							INNER JOIN carta c ON c.idsede = i0.idsede AND c.estado = 0
							WHERE i0.iditem = itcd.iditem
								AND EXISTS (SELECT 1 FROM carta_lista cl WHERE cl.idcarta = c.idcarta AND cl.iditem = i0.iditem)
							ORDER BY c.idcarta LIMIT 1)), 'ND')
					), JSON_OBJECT())) ORDER BY isub.descripcion), ']') AS json)
					FROM item_subitem isub
					WHERE isub.iditem_subitem_content = ic.iditem_subitem_content AND isub.estado = 0
				)
			) ORDER BY ic.iditem_subitem_content), ']') AS json) AS subitems
		FROM item_subitem_content ic
			INNER JOIN item_subitem_content_detalle itcd ON ic.iditem_subitem_content = itcd.iditem_subitem_content AND itcd.estado = 0
		WHERE itcd.iditem IN (" . implode(',', array_fill(0, count($ids), '?')) . ") AND ic.estado = 0
		GROUP BY itcd.iditem";

	try {
		$bd->bd->query('SET SESSION group_concat_max_len = 100000');
		$bd->prepare($sql);
		$bd->execute($ids);
		echo json_encode(array('success' => true, 'datos' => $bd->fetchAll()));
	} catch (Exception $e) {
		error_log('log_subitems_lote: ' . $e->getMessage());
		echo json_encode(array('success' => false, 'datos' => array(), 'error' => 'No se pudieron cargar las opciones'));
	}
