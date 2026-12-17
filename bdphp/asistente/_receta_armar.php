<?php
// Asistente IA - armar_receta (la tarjeta unica): plato (existente o nuevo via acciones/agregar_plato.php) + lineas
// (_receta_lineas.php) -> vista previa; y la escritura todo-o-nada dentro de la transaccion del asistente.
// Guardar como log_100.php op 301: lineas en item_ingrediente (borrar = DELETE fisico: porcedure_pwa_update_cantidad_item
// no filtra ii.estado), carta_lista.cantidad = 'SP', item.costo = suma (x-recetas.html) y costeoRecalcularSeguro.
require_once __DIR__ . '/_receta_lineas.php';

function recAgregarPlato(): array { return require __DIR__ . '/acciones/agregar_plato.php'; }

function recArmarReceta($bd, array $s, array $datos): array {
	$err = function ($m) { return array('errores' => array($m)); };
	$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
	$hayId = recPresente($datos, 'iditem');
	$hayNuevo = isset($datos['plato_nuevo']) && is_array($datos['plato_nuevo']) && $datos['plato_nuevo'];
	if ($hayId === $hayNuevo) { return $err('¿De qué plato es la receta? Usa listar_platos_receta o manda plato_nuevo.'); }
	$modo = isset($datos['modo']) && is_string($datos['modo']) && trim($datos['modo']) !== '' ? strtolower(trim($datos['modo'])) : 'reemplazar';
	if (!in_array($modo, array('reemplazar', 'agregar'), true)) { return $err('modo debe ser reemplazar o agregar.'); }

	$norm = array('modo' => $modo);
	$filas = array(); $avisos = array(); $viejas = array();
	if ($hayId) {
		$id = recEntero($datos['iditem']);
		$it = array();
		if ($id !== null) {
			asisQ($bd, 'SELECT iditem, descripcion, precio + 0 AS precio FROM item WHERE iditem = ? AND idorg = ? AND idsede = ? AND estado = 0', array($id, $o, $sd));
			$it = $bd->fetchAll();
		}
		if (!$it) { return $err('No encontré ese plato en tu local. Usa listar_platos_receta.'); }
		$plato = array('iditem' => (int)$it[0]['iditem'], 'nombre' => $it[0]['descripcion'], 'precio' => (float)$it[0]['precio'], 'nuevo' => null);
		$norm['iditem'] = $plato['iditem'];
		$filas[] = array('Plato', $plato['nombre']);
		$viejas = recRecetaActual($bd, $plato['iditem']);
		asisQ($bd, "SELECT COUNT(*) FROM carta_lista cl JOIN carta c ON c.idcarta = cl.idcarta AND c.idsede = ? WHERE cl.iditem = ? AND cl.cantidad <> 'SP'",
			array($sd, $plato['iditem']));
		$sinSp = (int)$bd->fetchColumn() > 0;
	} else {
		$ap = recAgregarPlato();
		if (!$ap['permiso']($s)) { return $err('Para crear un plato nuevo necesitas el permiso de agregar platos a la carta.'); }
		$v = $ap['validar']($bd, $s, $datos['plato_nuevo']);
		if (isset($v['errores'])) { return array('errores' => $v['errores']); }
		$plato = array('iditem' => null, 'nombre' => $v['datos']['nombre'], 'precio' => (float)$v['datos']['precio'], 'nuevo' => $v['datos']);
		$norm['plato_nuevo'] = $v['datos'];
		// agregar_plato reusa el item activo con ese nombre (mismo SELECT): su receta actual cuenta igual que con iditem
		asisQ($bd, 'SELECT iditem FROM item WHERE idorg = ? AND idsede = ? AND descripcion = ? AND estado = 0 ORDER BY iditem LIMIT 1',
			array($o, $sd, $plato['nombre']));
		$existe = $bd->fetchAll();
		foreach ($v['vista_previa']['filas'] as $f) { if ($f[0] !== 'Stock') { $filas[] = array($f[0], $f[1] . ($f[0] === 'Plato' && !$existe ? ' (nuevo)' : '')); } }
		$avisos = array_merge($avisos, $v['vista_previa']['avisos']);
		if ($existe) {
			$avisos[] = 'Ese plato ya existía; se usa ese';
			$viejas = recRecetaActual($bd, (int)$existe[0]['iditem']);
		}
		$sinSp = true; // agregar_plato lo pone en la carta con stock ND
	}

	$l = recLineas($bd, $s, isset($datos['lineas']) ? $datos['lineas'] : null);
	if (isset($l['error'])) { return $err($l['error']); }
	$norm['lineas'] = array_values($datos['lineas']);

	$reemplaza = $modo === 'reemplazar' && $viejas;
	// reemplazar borra TODAS las lineas al confirmar: si alguien cambio la receta despues de ver la tarjeta, se para
	if ($modo === 'reemplazar') {
		$firma = md5(json_encode(array_map(function ($x) { return $x['texto']; }, $viejas)));
		if (isset($datos['receta_antes']) && $datos['receta_antes'] !== $firma) {
			return $err("La receta de {$plato['nombre']} cambió mientras revisabas la tarjeta. Vuelve a pedirla para ver la receta actual.");
		}
		$norm['receta_antes'] = $firma;
	}
	if ($reemplaza) {
		$filas[] = array('Se quita', implode(', ', array_map(function ($x) { return $x['texto']; }, $viejas)));
		$avisos[] = 'Se reemplaza la receta actual (' . count($viejas) . ' ' . (count($viejas) === 1 ? 'ingrediente' : 'ingredientes') . ')';
	}
	foreach ($l['lineas'] as $x) { $filas[] = array(($reemplaza ? 'Entra' : 'Ingrediente') . ' ' . $x['n'], $x['texto']); }

	// sin costo: el margen no se inventa (caso ALITAS sin precio: salia 87%)
	$costo = 0.0; $faltan = array();
	foreach ($l['lineas'] as $x) {
		$costo += (float)$x['costo'];
		if ((float)$x['costo'] <= 0) { $faltan[$x['nombre']] = true; }
	}
	if (!$reemplaza) { foreach ($viejas as $x) { $costo += $x['costo']; } }
	$faltan = implode(', ', array_keys($faltan));
	$filas[] = array('Costo estimado', recSoles($costo) . ($faltan !== '' ? " (sin contar $faltan)" : ''));
	if ($plato['precio'] > 0) {
		$filas[] = array('Margen', $faltan !== '' ? "Aún no se sabe: falta el costo de $faltan"
			: recSoles($plato['precio'] - $costo) . ' (' . round(($plato['precio'] - $costo) * 100 / $plato['precio']) . '%)');
	}
	if ($sinSp) { $avisos[] = 'El stock del plato pasa a controlarse por la receta'; }
	// el "X va sin costo" de cada insumo nuevo se junta en un solo aviso
	$nuevoSinCosto = false; $avL = array();
	foreach ($l['avisos'] as $a) {
		$b = trim(preg_replace('/[^.]* va sin costo: el costo de la receta saldrá incompleto\. Ponlo con Cambiar algo o en tu próxima compra\.$/u', '', $a));
		if ($b !== $a) { $nuevoSinCosto = true; }
		if ($b !== '') { $avL[] = $b; }
	}
	if ($faltan !== '') {
		$avisos[] = "Para saber cuánto ganas con este plato falta el costo de $faltan. "
			. ($nuevoSinCosto ? 'Dime cuánto pagas por el insumo con Cambiar algo, o se completa solo cuando registres la compra en el almacén'
				: 'Se completa solo cuando registres la compra en el almacén');
	}
	$avisos = array_merge($avisos, $avL);

	// stock inicial de lo que se crea: se escribe en la tarjeta (opcional)
	$campos = array();
	foreach ($l['insumos'] as $n => $x) { if (!$x['existe']) { $campos['stock_i' . $n] = recCampoStock($x['nombre'], $x['info']['und_kardex']); } }
	foreach ($l['porciones'] as $n => $x) {
		if ($x['existe'] && empty($x['vincular'])) { continue; }
		$y = isset($x['propio']) ? $x['propio'] : null;
		// porción nueva de insumo nuevo: solo se pide el stock en porciones (pedir los dos contaba el mismo producto dos veces)
		if ($y !== null && !$y['existe'] && $x['existe']) { $campos['stock_ip' . $n] = recCampoStock($y['nombre'], $y['info']['und_kardex']); }
		if (!$x['existe']) { $campos['stock_p' . $n] = recCampoStock($x['nombre'], 'porciones'); }
	}

	// reemplazar borra SIEMPRE todas las filas del plato (cualquier estado): la venta no filtra ii.estado
	return array('datos' => $norm, 'plan' => array('plato' => $plato, 'borrar' => $modo === 'reemplazar', 'l' => $l),
		'vista_previa' => array('titulo' => 'Receta de ' . $plato['nombre'], 'filas' => $filas, 'avisos' => $avisos,
			'campos' => $campos ? $campos : (object)array()));
}

// lineas actuales con su costo vivo (como log.php op 1702)
function recRecetaActual($bd, int $iditem): array {
	asisQ($bd, "SELECT ii.descripcion, ii.cantidad + 0 AS cantidad, ii.cantidad_show, IFNULL(ii.und_medida, '') AS und, ii.viene_de,
			ROUND(IFNULL(c.costo, ii.costo + 0), 4) AS costo
		FROM item_ingrediente ii LEFT JOIN v_costeo_ingrediente c ON c.iditem_ingrediente = ii.iditem_ingrediente
		WHERE ii.iditem = ? AND ii.estado = 0 ORDER BY ii.iditem_ingrediente", array($iditem));
	$r = array();
	foreach ($bd->fetchAll() as $f) {
		$cant = $f['cantidad_show'] !== null && $f['cantidad_show'] !== '' ? $f['cantidad_show'] : recNum($f['cantidad'], 5);
		$und = $f['und'] !== '' ? ' ' . $f['und'] : ($f['viene_de'] === '2' ? ' UND' : '');
		$tipo = array('1' => 'porción', '2' => 'insumo', '3' => 'subreceta', '4' => 'plato')[(string)$f['viene_de']] ?? 'otro';
		$r[] = array('texto' => recNum($cant, 5) . $und . ' ' . $f['descripcion'], 'tipo' => $tipo, 'costo' => (float)$f['costo']);
	}
	return $r;
}

// Escribe todo (ya validado por recArmarReceta con la BD actual). Devuelve [iditem, cuantas lineas tiene la receta].
function recEscribirReceta($bd, array $s, array $plan, array $extra = array()): array {
	$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
	$l = $plan['l'];
	// stock inicial escrito en la tarjeta: se valida todo antes de escribir
	$stock = array();
	foreach ($l['insumos'] as $n => $x) { if (!$x['existe']) { $stock['stock_i' . $n] = recStockInicial($extra, 'stock_i' . $n, $x['nombre']); } }
	foreach ($l['porciones'] as $n => $x) {
		if ($x['existe'] && empty($x['vincular'])) { continue; }
		if (isset($x['propio']) && !$x['propio']['existe']) { $stock['stock_ip' . $n] = !$x['existe'] ? null : recStockInicial($extra, 'stock_ip' . $n, $x['propio']['nombre']); }
		$stock['stock_p' . $n] = $x['existe'] ? null : recStockInicial($extra, 'stock_p' . $n, $x['nombre']);
	}
	// 1. insumos nuevos (familias nuevas una sola vez por nombre)
	$ins = array(); $fams = array();
	foreach ($l['insumos'] as $n => $x) {
		if ($x['existe']) {
			$idps = $x['info']['idproducto_stock'] !== null ? $x['info']['idproducto_stock'] : recStockAsegurar($bd, $x['idproducto'], $x['idalmacen']);
			$ins[$n] = array('idproducto' => $x['idproducto'], 'idproducto_stock' => $idps);
			continue;
		}
		$idf = $x['idfamilia'];
		if ($idf === null) {
			if (!isset($fams[$x['familia_nueva']])) { $fams[$x['familia_nueva']] = recFamiliaCrear($bd, $s, $x['familia_nueva']); }
			$idf = $fams[$x['familia_nueva']];
		}
		$ins[$n] = recInsumoCrear($bd, $s, array('nombre' => $x['nombre'], 'idalmacen' => $x['idalmacen'], 'idfamilia' => $idf, 'costo' => $x['costo'], 'cfg' => $x['cfg']));
		if ($stock['stock_i' . $n] !== null) { recIngresoAlmacen($bd, $s, $x['idalmacen'], $ins[$n]['idproducto'], $stock['stock_i' . $n]); }
	}
	// 2. porciones nuevas y su vinculo
	$por = array();
	foreach ($l['porciones'] as $n => $x) {
		if ($x['existe'] && empty($x['vincular'])) { $por[$n] = $x['idporcion']; continue; }
		if ($x['existe']) {
			$por[$n] = $x['idporcion']; // existente sin vinculo: solo se vincula
		} else {
			$por[$n] = recPorcionCrear($bd, $s, $x['nombre']);
			if ($stock['stock_p' . $n] !== null) { recPorcionStockInicial($bd, $s, $por[$n], $stock['stock_p' . $n]); }
		}
		if ($x['calc'] !== null) {
			$i = $x['ins'];
			if ($x['linea'] !== null) { $i = array_merge($i, $ins[$x['linea']]); }
			$y = isset($x['propio']) ? $x['propio'] : null;
			if ($y !== null && $y['existe'] && $i['idproducto_stock'] === null) {
				$i['idproducto_stock'] = recStockAsegurar($bd, $y['idproducto'], $y['idalmacen']);
			} elseif ($y !== null && !$y['existe']) {
				$idf = $y['idfamilia'];
				if ($idf === null) {
					if (!isset($fams[$y['familia_nueva']])) { $fams[$y['familia_nueva']] = recFamiliaCrear($bd, $s, $y['familia_nueva']); }
					$idf = $fams[$y['familia_nueva']];
				}
				$i = array_merge($i, recInsumoCrear($bd, $s, array('nombre' => $y['nombre'], 'idalmacen' => $y['idalmacen'],
					'idfamilia' => $idf, 'costo' => $y['costo'], 'cfg' => $y['cfg'])));
				if ($stock['stock_ip' . $n] !== null) { recIngresoAlmacen($bd, $s, $y['idalmacen'], $i['idproducto'], $stock['stock_ip' . $n]); }
			}
			recPorcionVincular($bd, $s, $por[$n], $i, $x['calc']);
		}
	}
	// 3. plato nuevo: la accion agregar_plato (vuelve a validar) y su item por nombre, igual que ella lo elige
	$iditem = $plan['plato']['iditem'];
	if ($iditem === null) {
		$ap = recAgregarPlato();
		$ap['ejecutar']($bd, $s, $plan['plato']['nuevo'], array());
		asisQ($bd, 'SELECT iditem FROM item WHERE idorg = ? AND idsede = ? AND descripcion = ? AND estado = 0 ORDER BY iditem LIMIT 1',
			array($o, $sd, $plan['plato']['nuevo']['nombre']));
		$iditem = (int)$bd->fetchColumn();
		if ($iditem <= 0) { throw new Exception('asistente armar_receta: plato creado sin iditem'); }
	}
	// 4. receta
	if ($plan['borrar']) { asisQ($bd, 'DELETE FROM item_ingrediente WHERE iditem = ?', array($iditem)); }
	$idsPorcion = array();
	foreach ($l['lineas'] as $x) {
		$n = $x['n'];
		$id = $x['id'];
		if ($x['tipo'] === 'producto' && isset($ins[$n])) { $id = $ins[$n]['idproducto_stock']; }
		if ($x['tipo'] === 'porcion' && isset($por[$n])) { $id = $por[$n]; }
		if ($x['tipo'] === 'porcion') { $idsPorcion[] = (int)$id; }
		$vd = array('porcion' => '1', 'producto' => '2', 'subreceta' => '3')[$x['tipo']];
		asisQ($bd, "INSERT INTO item_ingrediente (descripcion, cantidad, costo, iditem, idporcion, idproducto_stock, idsubreceta, viene_de, necesario, und_medida, cantidad_show)
			VALUES (?, ?, ?, ?, ?, ?, ?, ?, '1', ?, ?)",
			array($x['descripcion'], $x['cantidad'], $x['costo'], $iditem, $vd === '1' ? (int)$id : 0, $vd === '2' ? (int)$id : 0,
				$vd === '3' ? (int)$id : 0, $vd, $x['und_medida'], $x['cantidad_show']));
	}
	asisQ($bd, "UPDATE carta_lista cl JOIN carta c ON c.idcarta = cl.idcarta AND c.idsede = ? SET cl.cantidad = 'SP' WHERE cl.iditem = ?", array($sd, $iditem));
	asisQ($bd, 'SELECT COUNT(*) AS n, IFNULL(SUM(ROUND(IFNULL(c.costo, ii.costo + 0), 4)), 0) AS costo FROM item_ingrediente ii
		LEFT JOIN v_costeo_ingrediente c ON c.iditem_ingrediente = ii.iditem_ingrediente WHERE ii.iditem = ? AND ii.estado = 0', array($iditem));
	$t = $bd->fetchAll();
	asisQ($bd, 'UPDATE item SET costo = ? WHERE iditem = ? AND idorg = ? AND idsede = ?', array(number_format((float)$t[0]['costo'], 2, '.', ''), $iditem, $o, $sd));
	costeoRecalcularSeguro($bd, $sd, 'asistente');
	return array($iditem, (int)$t[0]['n'], $idsPorcion);
}
