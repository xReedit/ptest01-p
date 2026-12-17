<?php
// Asistente IA - helpers de recetas: unidades, "producto para recetas", familias, insumos nuevos y costos.
// Lo usan acciones/insumo_receta.php, agregar_producto_almacen.php, porciones.php, porcionar.php y armar_receta.php.
// Funciones (no closures): las acciones se cargan con require varias veces; esto va con require_once.
// Todo SQL con ? ; idorg/idsede salen de $s (la sesion). Modelo legacy en el spec del asistente (recetas y porciones).
require_once __DIR__ . '/../costeo_recalculo.php';

// texto del usuario: sin espacios al borde ni dobles, en mayusculas (como guardan las pantallas)
function recTexto($v): string {
	if (!is_string($v) && !is_int($v) && !is_float($v)) { return ''; }
	return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string)$v)), 'UTF-8');
}
// numero para mostrar/guardar en varchar: 200 -> "200", 0.125 -> "0.125"
function recNum($n, int $dec = 4): string {
	$t = rtrim(rtrim(number_format((float)$n, $dec, '.', ''), '0'), '.');
	return ($t === '' || $t === '-0') ? '0' : $t;
}
function recSoles($n): string { return 'S/ ' . number_format((float)$n, 2, '.', ''); }
function recPresente(array $d, string $k): bool { return isset($d[$k]) && $d[$k] !== '' && $d[$k] !== null; }
function recEntero($v): ?int {
	if (is_int($v)) { return $v > 0 ? $v : null; }
	if (is_string($v) && preg_match('/^\s*[1-9]\d{0,9}\s*$/', $v)) { return (int)trim($v); }
	return null;
}
function recEsUnd($v): bool {
	return in_array(recTexto($v), array('UND', 'UNIDAD', 'UNIDADES', 'U', 'UN', 'UNID'), true);
}

// ---------------- unidades (tabla unidad_medida: globales + las de la org) ----------------
function recUnidades($bd, array $s): array {
	asisQ($bd, "SELECT idunidad_medida, unidad, abreviatura, tipo, conversion_a_base + 0 AS conv FROM unidad_medida
		WHERE estado = '0' AND (idorg IS NULL OR idorg = ?) ORDER BY idunidad_medida", array((int)$s['idorg']));
	$r = array();
	foreach ($bd->fetchAll() as $f) {
		$r[] = array('id' => (int)$f['idunidad_medida'], 'unidad' => (string)$f['unidad'], 'abrev' => (string)$f['abreviatura'],
			'tipo' => strtolower((string)$f['tipo']), 'conv' => (float)$f['conv']);
	}
	return $r;
}
// por id, abreviatura o nombre ("gr", "gramos", "kilo", 6); null si no existe
function recUnidad($bd, array $s, $v): ?array {
	$alias = array('G' => 'GR', 'GRS' => 'GR', 'GRAMO' => 'GR', 'KGS' => 'KG', 'KILO' => 'KG', 'KILOS' => 'KG', 'KILOGRAMO' => 'KG',
		'L' => 'LT', 'LTS' => 'LT', 'LITRO' => 'LT', 'MILILITRO' => 'ML', 'MLS' => 'ML', 'ONZA' => 'OZ');
	$id = recEntero($v);
	$t = recTexto($v);
	if (isset($alias[$t])) { $t = $alias[$t]; }
	foreach (recUnidades($bd, $s) as $u) {
		if ($id !== null ? $u['id'] === $id : ($t !== '' && (recTexto($u['abrev']) === $t || recTexto($u['unidad']) === $t))) { return $u; }
	}
	return null;
}

// ---------------- producto para recetas (x-producto-almacen-detalle.html) ----------------
// {und_kardex, cantidad_presentacion, und_conversion} -> config con factor = cantidad x kardex.base / conversion.base
function recConfigReceta($bd, array $s, $r): array {
	$err = function ($m) { return array('error' => $m); };
	if (!is_array($r) || !recPresente($r, 'und_kardex') || !recPresente($r, 'und_conversion')) {
		return $err('Para usarlo en recetas dime la unidad de compra, cuánto trae cada unidad y la unidad de receta. Usa listar_unidades.');
	}
	$k = recUnidad($bd, $s, $r['und_kardex']);
	if ($k === null) { return $err('No conozco la unidad "' . recTexto($r['und_kardex']) . '". Usa listar_unidades.'); }
	$c = recUnidad($bd, $s, $r['und_conversion']);
	if ($c === null) { return $err('No conozco la unidad "' . recTexto($r['und_conversion']) . '". Usa listar_unidades.'); }
	$cant = asisNum(isset($r['cantidad_presentacion']) ? $r['cantidad_presentacion'] : null);
	$cant = $cant === null ? null : round($cant, 4);
	if ($cant === null || $cant <= 0 || $cant > 100000) { return $err('Escribe cuánto trae cada unidad (mayor a 0).'); }
	if ($k['tipo'] !== $c['tipo']) {
		return $err("La unidad de compra ({$k['abrev']}) y la de receta ({$c['abrev']}) deben ser del mismo tipo: peso con peso, volumen con volumen.");
	}
	$factor = round($cant * $k['conv'] / $c['conv'], 5);
	// factor_conversion decimal(10,5) se satura en 99999.99999: la pantalla bloquea >= 99999
	if ($factor >= 99999) {
		return $err('La presentación no cuadra: ' . recNum($cant) . " {$k['abrev']} por unidad es demasiado. Revisa la unidad (¿ML o GR?).");
	}
	if ($factor < 0.00001) { return $err('La presentación es muy chica. Revisa la unidad.'); }
	return array('k' => $k, 'c' => $c, 'cant' => $cant, 'factor' => $factor);
}

// costo_conversion decimal(7,7): como producto-service.php calc-costo-conversion (precio / stock / factor).
// ponytail: sin stock (division por cero en la pantalla) usa precio_unitario / factor. Se satura en 0.9999999.
function recCostoConversion(float $precio, float $stock, float $precioUnit, float $factor): float {
	if ($factor <= 0) { return 0.0; }
	$cc = ($stock > 0 && $precio > 0) ? $precio / $stock / $factor : $precioUnit / $factor;
	return round(min(max($cc, 0), 0.9999999), 7);
}

// Escribe la config (o la apaga con $cfg null), recalcula costo_conversion y sincroniza las recetas que ya lo usan
// (log_compras.php recetasSincronizarProducto, acotado a esta sede). Devuelve cuantas lineas de receta cambiaron.
function recAplicarConfig($bd, array $s, int $idproducto, ?array $cfg): int {
	$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
	if ($cfg === null) {
		// la pantalla, sin el check de receta, guarda cantidad_presentacion 0 y deja las unidades
		asisQ($bd, "UPDATE producto SET para_receta = '0', cantidad_presentacion = 0 WHERE idproducto = ? AND idorg = ? AND idsede = ?",
			array($idproducto, $o, $sd));
		return 0;
	}
	asisQ($bd, "UPDATE producto SET para_receta = '1', idunidad_kardex = ?, cantidad_presentacion = ?, idunidad_conversion = ?, factor_conversion = ?
		WHERE idproducto = ? AND idorg = ? AND idsede = ?",
		array($cfg['k']['id'], $cfg['cant'], $cfg['c']['id'], $cfg['factor'], $idproducto, $o, $sd));
	asisQ($bd, 'SELECT precio + 0 AS precio, precio_unitario + 0 AS pu FROM producto WHERE idproducto = ?', array($idproducto));
	$p = $bd->fetchAll();
	asisQ($bd, 'SELECT IFNULL(SUM(ps.stock), 0) FROM producto_stock ps JOIN almacen a ON a.idalmacen = ps.idalmacen AND a.idsede = ?
		WHERE ps.idproducto = ? AND ps.estado = 0', array($sd, $idproducto));
	$stock = (float)$bd->fetchColumn();
	$cc = recCostoConversion((float)$p[0]['precio'], $stock, (float)$p[0]['pu'], (float)$cfg['factor']);
	asisQ($bd, 'UPDATE producto SET costo_conversion = ? WHERE idproducto = ?', array($cc, $idproducto));

	$n = 0;
	foreach (array('subreceta_ingrediente', 'item_ingrediente') as $tb) { // lista blanca fija
		$extra = $tb === 'item_ingrediente' ? ', t.factor_conversion = ROUND(p.factor_conversion, 4)' : '';
		$st = asisQ($bd, "UPDATE $tb t
			JOIN producto_stock ps ON ps.idproducto_stock = t.idproducto_stock
			JOIN producto p ON p.idproducto = ps.idproducto
			LEFT JOIN unidad_medida uc ON uc.idunidad_medida = p.idunidad_conversion
			SET t.cantidad = ROUND((t.cantidad_show + 0) / p.factor_conversion, 5)$extra
			WHERE ps.idproducto = ? AND p.idsede = ? AND t.estado = 0 AND t.viene_de = '2' AND p.factor_conversion > 0 AND p.factor_conversion < 99999
				AND (t.cantidad_show + 0) > 0 AND (IFNULL(t.und_medida, '') = '' OR t.und_medida = uc.abreviatura)", array($idproducto, $sd));
		$n += $st->affected_rows;
	}
	if ($n > 0) { costeoRecalcularSeguro($bd, $sd, 'asistente'); }
	return $n;
}

// ---------------- familias (como log_compras.php producto-crear) ----------------
// idproducto_familia de esta sede o familia_nueva (si ya existe con ese nombre, se usa la existente)
function recFamiliaResolver($bd, array $s, array $d): array {
	$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
	if (recPresente($d, 'idproducto_familia')) {
		$idf = is_string($d['idproducto_familia']) || is_int($d['idproducto_familia']) ? trim((string)$d['idproducto_familia']) : '';
		if ($idf !== '' && strlen($idf) <= 10) {
			asisQ($bd, 'SELECT idproducto_familia, descripcion FROM producto_familia WHERE idproducto_familia = ? AND idorg = ? AND idsede = ? AND estado = 0',
				array($idf, $o, $sd));
			$r = $bd->fetchAll();
			if ($r) { return array('familia' => $r[0], 'nueva' => null); }
		}
		return array('error' => 'No encontré esa familia en tu local.');
	}
	$nueva = recTexto(isset($d['familia_nueva']) ? $d['familia_nueva'] : '');
	if ($nueva === '') { return array('error' => '¿De qué familia es? Usa listar_familias o dime el nombre de una nueva.'); }
	if (mb_strlen($nueva, 'UTF-8') > 80) { return array('error' => 'El nombre de la familia es muy largo (máximo 80 letras).'); }
	asisQ($bd, 'SELECT idproducto_familia, descripcion FROM producto_familia WHERE idorg = ? AND idsede = ? AND estado = 0 AND UPPER(TRIM(descripcion)) = ?
		ORDER BY idproducto_familia LIMIT 1', array($o, $sd, $nueva));
	$r = $bd->fetchAll();
	return $r ? array('familia' => $r[0], 'nueva' => null) : array('familia' => null, 'nueva' => $nueva);
}
// el trigger setid pone el id ('f' + correlativo); se lee por nombre
function recFamiliaCrear($bd, array $s, string $descripcion): string {
	$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
	asisQ($bd, "INSERT INTO producto_familia (idproducto_familia, idorg, idsede, descripcion, estado, img) VALUES ('0', ?, ?, ?, 0, '')",
		array($o, $sd, $descripcion));
	asisQ($bd, 'SELECT idproducto_familia FROM producto_familia WHERE idorg = ? AND idsede = ? AND estado = 0 AND descripcion = ?
		ORDER BY idproducto_familia DESC LIMIT 1', array($o, $sd, $descripcion));
	$r = $bd->fetchAll();
	if (!$r) { throw new Exception('asistente recetas: familia creada sin id'); }
	return (string)$r[0]['idproducto_familia'];
}

// ---------------- insumos ----------------
// Fila de stock activa del producto en ese almacen (indice unico producto+almacen): crea o reactiva en 0
function recStockAsegurar($bd, int $idproducto, int $idalmacen): int {
	asisQ($bd, 'SELECT idproducto_stock, estado FROM producto_stock WHERE idproducto = ? AND idalmacen = ?', array($idproducto, $idalmacen));
	$r = $bd->fetchAll();
	if (!$r) {
		asisQ($bd, 'INSERT INTO producto_stock (idproducto, idalmacen, stock) VALUES (?, ?, 0)', array($idproducto, $idalmacen));
		return (int)$bd->lastInsertId();
	}
	if ((int)$r[0]['estado'] !== 0) {
		asisQ($bd, 'UPDATE producto_stock SET estado = 0, stock = 0 WHERE idproducto_stock = ?', array((int)$r[0]['idproducto_stock']));
	}
	return (int)$r[0]['idproducto_stock'];
}

// Insumo nuevo de receta: stock 0 y sin ingreso. precio = precio_unitario = costo de 1 unidad (no hay lote).
// $p: nombre, idalmacen, idfamilia (string) , costo (string), cfg (recConfigReceta o null)
function recInsumoCrear($bd, array $s, array $p): array {
	$cfg = $p['cfg'];
	$cc = $cfg !== null ? recCostoConversion(0, 0, (float)$p['costo'], (float)$cfg['factor']) : 0;
	asisQ($bd, "INSERT INTO producto (idorg, idsede, descripcion, codigo_barra, precio, precio_unitario, precio_venta, idproducto_familia,
			stock_minimo, img, para_receta, idunidad_kardex, cantidad_presentacion, idunidad_conversion, factor_conversion, costo_conversion)
		VALUES (?, ?, ?, '', ?, ?, '0.00', ?, '0', '', ?, ?, ?, ?, ?, ?)",
		array((int)$s['idorg'], (int)$s['idsede'], $p['nombre'], $p['costo'], $p['costo'], $p['idfamilia'],
			$cfg !== null ? '1' : '0', $cfg !== null ? $cfg['k']['id'] : null, $cfg !== null ? $cfg['cant'] : null,
			$cfg !== null ? $cfg['c']['id'] : null, $cfg !== null ? $cfg['factor'] : 0, $cc));
	$idproducto = (int)$bd->lastInsertId();
	return array('idproducto' => $idproducto, 'idproducto_stock' => recStockAsegurar($bd, $idproducto, (int)$p['idalmacen']));
}

// Insumo existente de la sede (por su fila de stock, o por producto si $idps es null) con lo que hace falta para
// recetas y costos. receta = se usa en GR/ML (para_receta con factor valido); si no, va en UND (unidad kardex).
// costo_und = costo por unidad de receta: costo_conversion como x-recetas.html; si no sirve, el costo vivo / factor.
function recInsumoInfo($bd, array $s, ?int $idps, ?int $idproducto = null): ?array {
	$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
	$sel = 'SELECT p.idproducto, p.descripcion, p.para_receta, p.factor_conversion + 0 AS factor, p.costo_conversion + 0 AS cc,
			uc.abreviatura AS abrc, uc.conversion_a_base + 0 AS convc, uc.tipo AS tipoc, uk.abreviatura AS abrk, IFNULL(m.merma_pct, 0) AS merma, ';
	$joins = ' LEFT JOIN unidad_medida uc ON uc.idunidad_medida = p.idunidad_conversion
		LEFT JOIN unidad_medida uk ON uk.idunidad_medida = p.idunidad_kardex
		LEFT JOIN costeo_insumo_merma m ON m.idproducto = p.idproducto ';
	if ($idps !== null) {
		asisQ($bd, $sel . 'ps.idproducto_stock, ps.stock + 0 AS stock, a.descripcion AS almacen, IFNULL(ci.costo_kardex, 0) AS costo_kardex
			FROM producto_stock ps
			JOIN almacen a ON a.idalmacen = ps.idalmacen AND a.idorg = ? AND a.idsede = ? AND a.estado = 0
			JOIN producto p ON p.idproducto = ps.idproducto AND p.idorg = ? AND p.idsede = ? AND p.estado = 0
			LEFT JOIN v_costeo_insumo ci ON ci.idproducto_stock = ps.idproducto_stock' . $joins . '
			WHERE ps.idproducto_stock = ? AND ps.estado = 0', array($o, $sd, $o, $sd, $idps));
	} else {
		asisQ($bd, $sel . "NULL AS idproducto_stock, 0 AS stock, '' AS almacen, p.precio_unitario + 0 AS costo_kardex
			FROM producto p" . $joins . 'WHERE p.idproducto = ? AND p.idorg = ? AND p.idsede = ? AND p.estado = 0', array((int)$idproducto, $o, $sd));
	}
	$r = $bd->fetchAll();
	if (!$r) { return null; }
	$f = $r[0];
	$factor = (float)$f['factor'];
	$receta = $f['para_receta'] === '1' && $factor > 0 && $factor < 99999 && $f['abrc'] !== null;
	$ck = (float)$f['costo_kardex'];
	$cc = (float)$f['cc'];
	return array('idproducto' => (int)$f['idproducto'], 'idproducto_stock' => $f['idproducto_stock'] === null ? null : (int)$f['idproducto_stock'],
		'nombre' => $f['descripcion'], 'almacen' => $f['almacen'], 'stock' => (float)$f['stock'], 'receta' => $receta,
		'und' => $receta ? $f['abrc'] : 'UND', 'und_kardex' => $f['abrk'] !== null && $f['abrk'] !== '' ? $f['abrk'] : 'UND',
		'convc' => (float)$f['convc'], 'tipoc' => strtolower((string)$f['tipoc']), 'factor' => $receta ? $factor : 1.0,
		'costo_kardex' => $ck, 'merma' => (float)$f['merma'],
		'costo_und' => $receta ? (($cc > 0 && $cc < 0.9999999) ? $cc : $ck / $factor) : $ck);
}

// Mismo dato para un insumo que se crea en la tarjeta (todavia sin id)
function recInsumoInfoNuevo(string $nombre, float $costo, ?array $cfg): array {
	return array('idproducto' => null, 'idproducto_stock' => null, 'nombre' => $nombre, 'almacen' => '', 'stock' => 0.0,
		'receta' => $cfg !== null, 'und' => $cfg !== null ? $cfg['c']['abrev'] : 'UND', 'und_kardex' => $cfg !== null ? $cfg['k']['abrev'] : 'UND',
		'convc' => $cfg !== null ? $cfg['c']['conv'] : 0.0, 'tipoc' => $cfg !== null ? $cfg['c']['tipo'] : '',
		'factor' => $cfg !== null ? (float)$cfg['factor'] : 1.0, 'costo_kardex' => $costo, 'merma' => 0.0,
		'costo_und' => $cfg !== null ? $costo / (float)$cfg['factor'] : $costo);
}

// ingreso de almacen como log.php op 1806 (tipo 1 = entrada). Motivo (tabla global): AJUSTE INVENTARIO para que la
// carga inicial no salga como compra en los reportes; si no existe, el primer motivo de entrada activo
function recIngresoAlmacen($bd, array $s, int $idalmacen, int $idproducto, string $cantidad): void {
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
}

// stock inicial escrito en la tarjeta (campos stock_*): '' = sin stock; si no, numero >= 0 con hasta 3 decimales
function recStockInicial(array $extra, string $k, string $nombre): ?string {
	$v = isset($extra[$k]) ? trim((string)$extra[$k]) : '';
	if ($v === '') { return null; }
	$n = asisNum($v);
	if ($n === null || $n < 0 || $n >= 1000000) { throw new AsisError("El stock inicial de $nombre no es válido."); }
	$n = round($n, 3);
	return $n > 0 ? recNum($n, 3) : null;
}

// campo de la tarjeta para el stock inicial (se escribe ahi, la IA no lo ve)
function recCampoStock(string $nombre, string $und): array {
	return array('tipo' => 'numero', 'etiqueta' => "Stock inicial de $nombre ($und), opcional", 'max' => 10);
}
