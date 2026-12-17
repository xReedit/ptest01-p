<?php
// Asistente IA - helpers de porciones: crear, "de que insumo sale" (conversion para mostrar + rendimiento para el costo),
// usos en recetas. Lo usan acciones/porciones.php, porcionar.php y armar_receta.php (via _receta_armar.php).
// Tablas: porcion (estado 0 = activa), porcion_unidad_conversion (log_009.php op 122), costeo_porcion_rendimiento
// (log_costeo.php rendimiento-guardar; cantidad_por_porcion en la unidad kardex del insumo: OCTAVO = 0.125 de POLLO).
require_once __DIR__ . '/_receta.php';

// porcion activa de la sede con su vinculo (si tiene) y su costo como x-recetas.html (log.php op 1701)
function recPorcionInfo($bd, array $s, int $idporcion): ?array {
	$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
	asisQ($bd, 'SELECT po.idporcion, po.descripcion, po.stock + 0 AS stock, r.idproducto_stock, r.cantidad_por_porcion + 0 AS cpp,
			ROUND(vp.costo_porcion, 2) AS costo_vp, IFNULL(pr.precio_unitario + 0, 0) * IFNULL(po.peso + 0, 0) AS costo_peso
		FROM porcion po
		LEFT JOIN costeo_porcion_rendimiento r ON r.idporcion = po.idporcion
		LEFT JOIN v_costeo_porcion vp ON vp.idporcion = po.idporcion
		LEFT JOIN producto pr ON pr.idproducto = po.idproducto_de AND pr.idorg = po.idorg AND pr.idsede = po.idsede AND pr.estado = 0
		WHERE po.idporcion = ? AND po.idorg = ? AND po.idsede = ? AND po.estado = 0', array($idporcion, $o, $sd));
	$r = $bd->fetchAll();
	if (!$r) { return null; }
	$f = $r[0];
	$ins = $f['idproducto_stock'] !== null ? recInsumoInfo($bd, $s, (int)$f['idproducto_stock']) : null;
	return array('idporcion' => (int)$f['idporcion'], 'nombre' => $f['descripcion'], 'stock' => (float)$f['stock'],
		'cpp' => $ins !== null ? (float)$f['cpp'] : null, 'insumo' => $ins,
		'costo' => $f['costo_vp'] !== null ? (float)$f['costo_vp'] : round((float)$f['costo_peso'], 2));
}

// texto final: como se sube el stock de cada porcion (max 3). Con insumo: compra + porcionar; sin insumo: a mano o vincular
function recPorcionComoSube($bd, array $s, array $ids): string {
	$t = array();
	foreach (array_slice(array_values(array_unique($ids)), 0, 3) as $id) {
		$p = recPorcionInfo($bd, $s, (int)$id);
		if ($p === null) { continue; }
		$ins = $p['insumo'];
		if ($ins !== null && $p['cpp'] > 0) {
			$salen = recNum(round(1 / $p['cpp'], 2));
			$t[] = "Para subir el stock de {$p['nombre']}: registra la compra de {$ins['nombre']} en el almacén y luego porciónalo "
				. "(dime \"porciona 2 {$ins['und_kardex']} de {$ins['nombre']}\"); de 1 {$ins['und_kardex']} salen $salen.";
		} else {
			$t[] = "{$p['nombre']} no sale de ningún insumo: su stock se sube a mano en Porciones, o dime de qué insumo sale y lo vinculo.";
		}
	}
	return $t ? ' ' . implode(' ', $t) : '';
}

// porcion activa con ese nombre en la sede (collation _ci: no distingue mayusculas)
// busca con y sin el prefijo PORCION: "PORCION LOMO 200GR" encuentra tambien la vieja "LOMO 200GR"
function recPorcionPorNombre($bd, array $s, string $nombre): ?int {
	$sin = preg_replace('/^PORCI[OÓ]N(ES)?\s+/u', '', $nombre);
	asisQ($bd, 'SELECT idporcion FROM porcion WHERE idorg = ? AND idsede = ? AND estado = 0 AND TRIM(descripcion) IN (?, ?)
		ORDER BY TRIM(descripcion) = ? DESC, idporcion LIMIT 1',
		array((int)$s['idorg'], (int)$s['idsede'], $nombre, $sin, $nombre));
	$r = $bd->fetchAll();
	return $r ? (int)$r[0]['idporcion'] : null;
}

// nombre de porcion: mayusculas, max 50, sin < > " `; siempre empieza con PORCION (pedido del usuario: PORCION LOMO 200GR)
function recPorcionNombre($v): array {
	$t = asisTextoSeguro(recTexto($v));
	if ($t === null) { return array('error' => 'El nombre de la porción tiene caracteres que no se pueden guardar.'); }
	if ($t === '') { return array('error' => 'Falta el nombre de la porción.'); }
	if (!preg_match('/^PORCI[OÓ]N(ES)?\b/u', $t)) { $t = 'PORCION ' . $t; }
	if (mb_strlen($t, 'UTF-8') > 50) { return array('error' => 'El nombre de la porción es muy largo (máximo 50 letras).'); }
	return array('nombre' => $t);
}

// stock inicial de una porcion recien creada: como log_009.php op 10 (porcion.stock + porcion_historial 'Aumenta')
function recPorcionStockInicial($bd, array $s, int $idporcion, string $cant): void {
	asisQ($bd, 'UPDATE porcion SET stock = stock + ? WHERE idporcion = ? AND idsede = ?', array($cant, $idporcion, (int)$s['idsede']));
	asisQ($bd, 'SELECT stock FROM porcion WHERE idporcion = ?', array($idporcion));
	$total = (string)$bd->fetchColumn();
	asisQ($bd, "INSERT INTO porcion_historial (tipo_movimiento, idtipo_movimiento_stock, fecha_date, fecha, hora, cantidad, idusuario, idsede, idporcion, stock_total)
		VALUES ('Aumenta', 1, CURDATE(), CURDATE(), DATE_FORMAT(NOW(), '%h:%i %p'), ?, ?, ?, ?, ?)",
		array($cant, (int)$s['idusuario'], (int)$s['idsede'], $idporcion, $total));
}

// como sp_insertar_porcion_con_codigo sin codigo unico
function recPorcionCrear($bd, array $s, string $nombre): int {
	asisQ($bd, "INSERT INTO porcion (descripcion, peso, stock, idorg, idsede, idporcion_codigo_unico, estado, idproducto_de)
		VALUES (?, '', 0, ?, ?, NULL, 0, 0)", array($nombre, (int)$s['idorg'], (int)$s['idsede']));
	return (int)$bd->lastInsertId();
}

// "de" = {salen} o {peso, unidad} sobre el insumo $ins (recInsumoInfo / recInsumoInfoNuevo).
// rend = cantidad del insumo (unidad kardex) por porcion; factor = porciones que salen de 1 unidad.
function recPorcionDeCalc($bd, array $s, array $de, array $ins, string $porcion): array {
	$err = function ($m) { return array('error' => $m); };
	$haySalen = recPresente($de, 'salen');
	$hayPeso = recPresente($de, 'peso');
	if ($haySalen === $hayPeso) { return $err('Dime cuántas porciones salen de 1 ' . $ins['nombre'] . ' o cuánto pesa cada porción.'); }
	$extra = '';
	if ($haySalen) {
		$salen = asisNum($de['salen']);
		if ($salen === null || $salen <= 0 || $salen > 10000) { return $err('Cuántas porciones salen debe ser un número mayor a 0.'); }
		$rend = round(1 / $salen, 6);
	} else {
		if (!$ins['receta']) { return $err('Primero configura ese insumo para recetas (insumo_receta)'); }
		$peso = asisNum($de['peso']);
		if ($peso === null || $peso <= 0) { return $err('El peso de la porción debe ser mayor a 0.'); }
		$u = recUnidad($bd, $s, isset($de['unidad']) ? $de['unidad'] : '');
		if ($u === null || $u['tipo'] !== $ins['tipoc']) { return $err("El peso de la porción va en {$ins['und']} o en otra unidad de {$ins['tipoc']}."); }
		$rend = round(($peso * $u['conv'] / $ins['convc']) / $ins['factor'], 6);
		$extra = ' (' . recNum($peso) . ' ' . $u['abrev'] . ' c/u)';
	}
	if ($rend < 0.000001 || $rend > 1000000) { return $err('Revisa el peso de la porción: no cuadra con la presentación del insumo.'); }
	$factor = round(1 / $rend, 4);
	if ($factor < 0.0001) { return $err('Revisa el peso de la porción: no cuadra con la presentación del insumo.'); }
	$costo = $ins['costo_kardex'] > 0 ? $ins['costo_kardex'] * $rend / (1 - min($ins['merma'], 90) / 100) : null;
	return array('rend' => $rend, 'factor' => $factor, 'costo' => $costo,
		'texto' => '1 ' . $ins['nombre'] . ' = ' . recNum($factor) . ' ' . $porcion . $extra);
}

// Conversion para mostrar (upsert como op 122) + rendimiento para el costo (upsert como rendimiento-guardar, sin tocar
// la merma del insumo) + porcion.idproducto_de (lo usa op 1701 y el porcionado de op 2)
function recPorcionVincular($bd, array $s, int $idporcion, array $ins, array $calc): void {
	asisQ($bd, 'SELECT idporcion_unidad_conversion FROM porcion_unidad_conversion WHERE idporcion = ? AND activo = 1 ORDER BY idporcion_unidad_conversion LIMIT 1',
		array($idporcion));
	$r = $bd->fetchAll();
	$nombre = mb_substr($ins['nombre'], 0, 100, 'UTF-8');
	if ($r) {
		asisQ($bd, 'UPDATE porcion_unidad_conversion SET nombre_unidad_alternativa = ?, factor_conversion = ? WHERE idporcion_unidad_conversion = ?',
			array($nombre, $calc['factor'], (int)$r[0]['idporcion_unidad_conversion']));
	} else {
		asisQ($bd, 'INSERT INTO porcion_unidad_conversion (idporcion, nombre_unidad_alternativa, factor_conversion, activo) VALUES (?, ?, ?, 1)',
			array($idporcion, $nombre, $calc['factor']));
	}
	asisQ($bd, 'INSERT INTO costeo_porcion_rendimiento (idporcion, idproducto_stock, cantidad_por_porcion, idsede, idusuario) VALUES (?, ?, ?, ?, ?)
		ON DUPLICATE KEY UPDATE idproducto_stock = VALUES(idproducto_stock), cantidad_por_porcion = VALUES(cantidad_por_porcion), idusuario = VALUES(idusuario)',
		array($idporcion, (int)$ins['idproducto_stock'], $calc['rend'], (int)$s['idsede'], (int)$s['idusuario']));
	asisQ($bd, 'UPDATE porcion SET idproducto_de = ? WHERE idporcion = ? AND idsede = ?', array((int)$ins['idproducto'], $idporcion, (int)$s['idsede']));
}

// donde se usa la porcion en la sede: {platos (recetas), subrecetas, opciones (item_subitem de platos)} con nombres
function recPorcionUsos($bd, array $s, int $idporcion): array {
	$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
	$nombres = function () use ($bd) { return array_map(function ($f) { return $f['descripcion']; }, $bd->fetchAll()); };
	asisQ($bd, "SELECT DISTINCT i.descripcion FROM item_ingrediente ii
		JOIN item i ON i.iditem = ii.iditem AND i.idorg = ? AND i.idsede = ? AND i.estado = 0
		WHERE ii.idporcion = ? AND ii.estado = 0 AND ii.viene_de = '1' ORDER BY i.descripcion", array($o, $sd, $idporcion));
	$platos = $nombres();
	// subreceta_ingrediente solo tiene PK: se parte de las subrecetas de la sede para que el recorrido quede acotado
	asisQ($bd, "SELECT DISTINCT s.descripcion FROM subreceta s
		JOIN subreceta_ingrediente si ON si.idsubreceta = s.idsubreceta AND si.idporcion = ? AND si.estado = 0 AND si.viene_de = '1'
		WHERE s.idorg = ? AND s.idsede = ? AND s.estado = 0 ORDER BY s.descripcion", array($idporcion, $o, $sd));
	$subrecetas = $nombres();
	// opciones de un plato que descuentan la porcion (indice item_subitem.idporcion)
	asisQ($bd, 'SELECT DISTINCT i.descripcion FROM item_subitem isi
		JOIN item i ON i.iditem = isi.iditem AND i.idorg = ? AND i.idsede = ? AND i.estado = 0
		WHERE isi.idporcion = ? AND isi.estado = 0 ORDER BY i.descripcion', array($o, $sd, $idporcion));
	return array('platos' => $platos, 'subrecetas' => $subrecetas, 'opciones' => $nombres());
}

// "de" de la IA con idproducto_stock de la sede -> insumo; null si no es de la sede
function recPorcionDeInsumo($bd, array $s, array $de): ?array {
	$id = recEntero(isset($de['idproducto_stock']) ? $de['idproducto_stock'] : null);
	return $id === null ? null : recInsumoInfo($bd, $s, $id);
}
