<?php
// Asistente IA - armar_receta: valida las lineas de la tarjeta (insumos nuevos, porciones nuevas y cada ingrediente)
// sin escribir nada. Devuelve {error} o {insumos, porciones, lineas, avisos} para _receta_armar.php.
// Lineas de item_ingrediente como log_100.php op 301 / x-recetas.html: viene_de 1 porcion (cantidad = porciones),
// 2 producto (cantidad = cantidad_show / factor si es para recetas; si no, unidades), 3 subreceta. cantidad decimal(7,5).
require_once __DIR__ . '/_receta_porcion.php';

define('REC_MAX_LINEAS', 40);
define('REC_MAX_INSUMOS', 15);
define('REC_MAX_PORCIONES', 10);
define('REC_CANT_MAX', 99.99999);

// "insumo nuevo, se compra por KG a S/ 80.00": la tarjeta muestra como se compra (caso OSTRAS creado por UND sin que se viera)
function recInsumoNuevoTxt(array $x): string {
	return 'insumo nuevo, se compra por ' . $x['info']['und_kardex'] . ((float)$x['costo'] > 0 ? ' a ' . recSoles((float)$x['costo']) : ' sin costo');
}

// insumo_nuevo de la linea $n (1 = primera): el existente con ese nombre o uno a crear con stock 0
function recLineaInsumoNuevo($bd, array $s, $x, int $n): array {
	$e = function ($m) use ($n) { return array('error' => "Línea $n: $m"); };
	if (!is_array($x)) { return $e('faltan los datos del insumo nuevo.'); }
	$nombre = asisTextoSeguro(recTexto(isset($x['nombre']) ? $x['nombre'] : ''));
	if ($nombre === null) { return $e('el nombre del insumo tiene caracteres que no se pueden guardar.'); }
	if ($nombre === '') { return $e('falta el nombre del insumo.'); }
	if (mb_strlen($nombre, 'UTF-8') > 80) { return $e('el nombre del insumo es muy largo (máximo 80 letras).'); }
	$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
	$alm = null;
	$ida = recEntero(isset($x['idalmacen']) ? $x['idalmacen'] : null);
	if ($ida !== null) {
		asisQ($bd, 'SELECT idalmacen, descripcion, bodega FROM almacen WHERE idalmacen = ? AND idorg = ? AND idsede = ? AND estado = 0', array($ida, $o, $sd));
		$r = $bd->fetchAll();
		if ($r) { $alm = $r[0]; }
	}
	asisQ($bd, 'SELECT idproducto FROM producto WHERE idorg = ? AND idsede = ? AND estado = 0 AND UPPER(descripcion) = ? ORDER BY idproducto LIMIT 1',
		array($o, $sd, $nombre));
	$r = $bd->fetchAll();
	if ($r) {
		// ya existe: se usa su fila de stock (la del almacen pedido o cualquiera de la sede); sin ninguna, se crea en 0
		$idp = (int)$r[0]['idproducto'];
		asisQ($bd, 'SELECT ps.idproducto_stock FROM producto_stock ps JOIN almacen a ON a.idalmacen = ps.idalmacen AND a.idsede = ? AND a.estado = 0
			WHERE ps.idproducto = ? AND ps.estado = 0 ORDER BY (ps.idalmacen = ?) DESC, ps.idalmacen LIMIT 1', array($sd, $idp, $ida === null ? 0 : $ida));
		$ps = $bd->fetchAll();
		if (!$ps && $alm === null) { return $e('no encontré ese almacén en tu local. Usa listar_almacenes.'); }
		$info = $ps ? recInsumoInfo($bd, $s, (int)$ps[0]['idproducto_stock']) : recInsumoInfo($bd, $s, null, $idp);
		if ($info !== null && $info['almacen'] === '' && $alm !== null) { $info['almacen'] = $alm['descripcion']; }
		return array('existe' => true, 'nombre' => $nombre, 'idproducto' => $idp, 'idalmacen' => $ps ? null : (int)$alm['idalmacen'],
			'info' => $info, 'aviso' => "$nombre ya existía; se usa ese");
	}
	if ($alm === null) { return $e('no encontré ese almacén en tu local. Usa listar_almacenes.'); }
	$fam = recFamiliaResolver($bd, $s, $x);
	if (isset($fam['error'])) { return $e($fam['error']); }
	// sin costo se crea en 0 y se avisa (la propuesta sale ya; el costo se corrige con Cambiar algo o en la proxima compra)
	$sinCosto = !recPresente($x, 'costo_unitario');
	$costo = $sinCosto ? 0.0 : asisNum($x['costo_unitario']);
	if ($costo === null || $costo < 0 || $costo >= 1000000) { return $e("el costo de $nombre no es válido."); }
	$costo = round($costo, 2);
	$cfg = null;
	if (isset($x['receta']) && $x['receta']) {
		$cfg = recConfigReceta($bd, $s, $x['receta']);
		if (isset($cfg['error'])) { return $e($cfg['error']); }
	} else {
		// unidad de compra obligatoria (caso OSTRAS: "el kilo esta 150" se creo por UND y la porcion salia de 1 UND).
		// KG/LT -> para recetas en GR/ML (1 KG = 1000 GR); UND -> por unidad
		$uc = recPresente($x, 'und_compra') ? recTexto($x['und_compra']) : '';
		if ($uc === '') { return $e("falta cómo se compra $nombre (por KG, UND, LT...). Pregúntalo."); }
		if (!recEsUnd($uc)) {
			$k = recUnidad($bd, $s, $uc);
			if ($k === null) { return $e("no conozco la unidad \"$uc\" para comprar $nombre. Usa KG, GR, LT, ML o UND."); }
			$cfg = recConfigReceta($bd, $s, array('und_kardex' => $k['abrev'], 'cantidad_presentacion' => 1,
				'und_conversion' => $k['tipo'] === 'peso' ? 'GR' : 'ML'));
			if (isset($cfg['error'])) { return $e($cfg['error']); }
		}
	}
	return array('existe' => false, 'nombre' => $nombre, 'idalmacen' => (int)$alm['idalmacen'], 'costo' => number_format($costo, 2, '.', ''),
		'idfamilia' => $fam['familia'] !== null ? (string)$fam['familia']['idproducto_familia'] : null, 'familia_nueva' => $fam['nueva'],
		'cfg' => $cfg, 'info' => array_merge(recInsumoInfoNuevo($nombre, $costo, $cfg), array('almacen' => $alm['descripcion'])),
		'aviso' => trim(((int)$alm['bodega'] === 1 ? "$nombre quedará en {$alm['descripcion']}, que también vende en la carta. " : '')
			. ($sinCosto ? "$nombre va sin costo: el costo de la receta saldrá incompleto. Ponlo con Cambiar algo o en tu próxima compra." : '')) ?: null);
}

// porcion_nueva de la linea $n: la existente con ese nombre o una a crear (con su "de", que puede ser un insumo de la tarjeta)
function recLineaPorcionNueva($bd, array $s, $x, int $n, array $insumos): array {
	$e = function ($m) use ($n) { return array('error' => "Línea $n: $m"); };
	if (!is_array($x)) { return $e('faltan los datos de la porción nueva.'); }
	$de = isset($x['de']) && is_array($x['de']) && $x['de'] ? $x['de'] : null;
	// porcion existente (por idporcion o por nombre): se usa; si aun no sale de ningun insumo y viene "de", se vincula aqui
	$po = null;
	if (recPresente($x, 'idporcion')) {
		$idp = recEntero($x['idporcion']);
		$po = $idp !== null ? recPorcionInfo($bd, $s, $idp) : null;
		if ($po === null) { return $e('no encontré esa porción en tu local. Usa listar_porciones.'); }
		$nombre = $po['nombre'];
	} else {
		$nom = recPorcionNombre(isset($x['descripcion']) ? $x['descripcion'] : '');
		if (isset($nom['error'])) { return $e($nom['error']); }
		$nombre = $nom['nombre'];
		$idp = recPorcionPorNombre($bd, $s, $nombre);
		$po = $idp !== null ? recPorcionInfo($bd, $s, $idp) : null;
		if ($po !== null) { $nombre = $po['nombre']; }
	}
	if ($po !== null && ($de === null || $po['insumo'] !== null)) {
		return array('existe' => true, 'nombre' => $nombre, 'idporcion' => $po['idporcion'], 'costo' => $po['costo'],
			'aviso' => "$nombre ya existía; se usa ese", 'de' => '');
	}
	$ins = null; $calc = null; $linea = null; $propio = null;
	if ($de !== null) {
		if (isset($de['insumo_nuevo'])) {
			// insumo que aun no existe y NO va en la receta (solo alimenta la porcion): LOMO en KG -> porcion LOMO 200GR
			$propio = recLineaInsumoNuevo($bd, $s, $de['insumo_nuevo'], $n);
			if (isset($propio['error'])) { return $propio; }
			$ins = $propio['info'];
		} elseif (recPresente($de, 'linea')) {
			$linea = recEntero($de['linea']);
			if ($linea === null || !isset($insumos[$linea])) { return $e('la porción sale de una línea que no es un insumo nuevo.'); }
			$ins = $insumos[$linea]['info'];
		} else {
			$ins = recPorcionDeInsumo($bd, $s, $de);
			if ($ins === null) { return $e('no encontré ese insumo en tu local. Usa listar_insumos.'); }
		}
		$calc = recPorcionDeCalc($bd, $s, $de, $ins, $nombre);
		if (isset($calc['error'])) { return $e($calc['error']); }
	}
	$deTxt = $ins !== null ? ', de ' . $ins['nombre'] . ($propio !== null && !$propio['existe'] ? ' (' . recInsumoNuevoTxt($propio) . ')' : '') : '';
	$aviso = $propio !== null ? $propio['aviso'] : null;
	if ($po !== null) { // existente sin vinculo: se vincula en esta tarjeta
		$aviso = trim("$nombre ya existía; ahora sale de {$ins['nombre']}. " . (string)$aviso);
		$deTxt = ', se vincula' . $deTxt;
	}
	return array('existe' => $po !== null, 'vincular' => $po !== null, 'idporcion' => $po !== null ? $po['idporcion'] : null,
		'nombre' => $nombre, 'ins' => $ins, 'calc' => $calc, 'linea' => $linea, 'propio' => $propio,
		'costo' => $calc !== null && $calc['costo'] !== null ? round($calc['costo'], 2) : 0.0, 'de' => $deTxt, 'aviso' => $aviso);
}

// cantidad de una linea ya resuelta: $ref = porcion | insumo (info) | subreceta
function recLineaCantidad($bd, array $s, array $x, int $n, string $tipo, array $ref): array {
	$e = function ($m) use ($n) { return array('error' => "Línea $n: $m"); };
	$cant = asisNum(isset($x['cantidad']) ? $x['cantidad'] : null);
	if ($cant === null || $cant <= 0) { return $e('la cantidad debe ser mayor a 0.'); }
	$uTxt = recTexto(isset($x['unidad']) ? $x['unidad'] : '');
	$nombre = $ref['nombre'];
	$esPorciones = $uTxt === '' || recEsUnd($uTxt) || in_array($uTxt, array('PORCION', 'PORCIONES', 'PORCIÓN', recTexto($nombre)), true);
	if ($tipo === 'producto' && $ref['receta']) {
		$u = $uTxt === '' ? recUnidad($bd, $s, $ref['und']) : recUnidad($bd, $s, $uTxt);
		if ($u === null || $u['tipo'] !== $ref['tipoc']) { return $e("$nombre va en {$ref['und']} o en otra unidad de {$ref['tipoc']}."); }
		$show = $cant * $u['conv'] / $ref['convc'];
		$cantidad = round($show / $ref['factor'], 5);
		$und = $ref['und'];
		$texto = recNum($cant) . " {$u['abrev']} $nombre";
		$costo = $ref['costo_und'] * $show;
		$tope = "unidades de $nombre";
	} else {
		if ($tipo === 'producto' && !$esPorciones) {
			return $e("$nombre se usa por unidad (UND). Para usarlo en GR o ML, primero configura ese insumo para recetas (insumo_receta).");
		}
		if ($tipo !== 'producto' && !$esPorciones) { return $e("$nombre va en porciones (por ejemplo 2 $nombre)."); }
		$show = $cant;
		$cantidad = round($cant, 5);
		$und = '';
		$texto = recNum($cant) . ($tipo === 'producto' ? ' UND ' : ' ') . $nombre;
		$costo = $ref['costo_und'] * $cant;
		$tope = $tipo === 'producto' ? "unidades de $nombre" : 'porciones';
	}
	if ($cantidad > REC_CANT_MAX) {
		return $e("$texto es demasiado: una receta usa hasta " . recNum(REC_CANT_MAX, 5) . " $tope por plato. Revisa la unidad.");
	}
	if ($cantidad < 0.00001) { return $e("la cantidad de $nombre es muy chica."); }
	$showTxt = recNum($show, 4);
	if (strlen($showTxt) > 10) { return $e("la cantidad de $nombre es muy grande."); }
	// producto: "ALMACEN | PRODUCTO" como lo guarda x-recetas.html (se ve de que almacen descuenta)
	$desc = $tipo === 'producto' && isset($ref['almacen']) && $ref['almacen'] !== '' ? $ref['almacen'] . ' | ' . $nombre : $nombre;
	return array('cantidad' => $cantidad, 'cantidad_show' => $showTxt, 'und_medida' => $und, 'texto' => $texto,
		'costo' => number_format(round($costo, 2), 2, '.', ''), 'descripcion' => mb_substr($desc, 0, 80, 'UTF-8'), 'nombre' => $nombre);
}

// todas las lineas: [{viene_de, ref (id o linea de lo nuevo), cantidad...}] + insumos/porciones nuevos + avisos
function recLineas($bd, array $s, $lineas): array {
	if (!is_array($lineas) || !$lineas) { return array('error' => 'Faltan los ingredientes de la receta.'); }
	if (count($lineas) > REC_MAX_LINEAS) { return array('error' => 'Son muchos ingredientes (máximo ' . REC_MAX_LINEAS . ' por receta).'); }
	$lineas = array_values($lineas);
	// la receta (B4) no salta los accesos de crear insumo (B5, como porciones.php) ni de crear/vincular porciones (B12)
	$admin = (int)$s['rol'] === 1;
	foreach ($lineas as $x) {
		$pn = is_array($x) && recPresente($x, 'porcion_nueva') && is_array($x['porcion_nueva']) ? $x['porcion_nueva'] : null;
		$insNuevo = (is_array($x) && recPresente($x, 'insumo_nuevo'))
			|| ($pn !== null && isset($pn['de']) && is_array($pn['de']) && recPresente($pn['de'], 'insumo_nuevo'));
		if ($insNuevo && !$admin && !asisTieneAcc((string)$s['acc'], 'B5')) { return array('error' => 'Crear el insumo necesita el acceso Almacén y Producto.'); }
		if ($pn !== null && !$admin && !asisTieneAcc((string)$s['acc'], 'B12')) { return array('error' => 'Crear o vincular porciones necesita el acceso Porciones.'); }
	}
	$claves = array('idporcion', 'idproducto_stock', 'idsubreceta', 'porcion_nueva', 'insumo_nuevo');
	$insumos = array(); $porciones = array(); $avisos = array(); $nombres = array();
	foreach (array('insumo_nuevo', 'porcion_nueva') as $k) { // primero los nuevos: una porcion puede salir de un insumo de otra linea
		foreach ($lineas as $i => $x) {
			$n = $i + 1;
			if (!is_array($x) || count(array_filter($claves, function ($c) use ($x) { return recPresente($x, $c); })) !== 1) {
				return array('error' => "Línea $n: di qué es: una porción, un insumo, una subreceta, o una porción o insumo nuevo.");
			}
			if (!recPresente($x, $k)) { continue; }
			$r = $k === 'insumo_nuevo' ? recLineaInsumoNuevo($bd, $s, $x[$k], $n) : recLineaPorcionNueva($bd, $s, $x[$k], $n, $insumos);
			if (isset($r['error'])) { return $r; }
			if (isset($nombres[$k][$r['nombre']])) { return array('error' => "Línea $n: {$r['nombre']} está dos veces como nuevo."); }
			$nombres[$k][$r['nombre']] = true;
			if ($r['aviso'] !== null) { $avisos[] = $r['aviso']; }
			if ($k === 'insumo_nuevo') { $insumos[$n] = $r; } else { $porciones[$n] = $r; }
		}
	}
	if (count($insumos) > REC_MAX_INSUMOS) { return array('error' => 'Son muchos insumos nuevos (máximo ' . REC_MAX_INSUMOS . ' por tarjeta).'); }
	if (count($porciones) > REC_MAX_PORCIONES) { return array('error' => 'Son muchas porciones nuevas (máximo ' . REC_MAX_PORCIONES . ' por tarjeta).'); }

	$res = array();
	foreach ($lineas as $i => $x) {
		$n = $i + 1;
		if (isset($insumos[$n])) {
			$tipo = 'producto'; $ref = $insumos[$n]['info'];
			$sufijo = $insumos[$n]['existe'] ? ' (de ' . $ref['almacen'] . ')' : ' (' . recInsumoNuevoTxt($insumos[$n]) . ', en ' . $ref['almacen'] . ')';
		} elseif (isset($porciones[$n])) {
			$p = $porciones[$n];
			$tipo = 'porcion'; $ref = array('nombre' => $p['nombre'], 'costo_und' => $p['costo']);
			$sufijo = !$p['existe'] ? " (porción nueva{$p['de']})" : (!empty($p['vincular']) ? " (porción existente{$p['de']})" : '');
		} elseif (recPresente($x, 'idporcion')) {
			$id = recEntero($x['idporcion']);
			$po = $id !== null ? recPorcionInfo($bd, $s, $id) : null;
			if ($po === null) { return array('error' => "Línea $n: no encontré esa porción en tu local. Usa listar_porciones."); }
			$tipo = 'porcion'; $ref = array('nombre' => $po['nombre'], 'costo_und' => $po['costo'], 'id' => $po['idporcion']); $sufijo = '';
		} elseif (recPresente($x, 'idproducto_stock')) {
			$id = recEntero($x['idproducto_stock']);
			$ref = $id !== null ? recInsumoInfo($bd, $s, $id) : null;
			if ($ref === null) { return array('error' => "Línea $n: no encontré ese insumo en tu local. Usa listar_insumos."); }
			$tipo = 'producto'; $sufijo = ' (de ' . $ref['almacen'] . ')';
		} else {
			$id = recEntero($x['idsubreceta']);
			$sr = array();
			if ($id !== null) {
				asisQ($bd, 'SELECT idsubreceta, descripcion, costo + 0 AS costo FROM subreceta WHERE idsubreceta = ? AND idorg = ? AND idsede = ? AND estado = 0',
					array($id, (int)$s['idorg'], (int)$s['idsede']));
				$sr = $bd->fetchAll();
			}
			if (!$sr) { return array('error' => "Línea $n: no encontré esa subreceta en tu local."); }
			$tipo = 'subreceta'; $ref = array('nombre' => $sr[0]['descripcion'], 'costo_und' => (float)$sr[0]['costo'], 'id' => $id); $sufijo = ' (subreceta)';
		}
		$c = recLineaCantidad($bd, $s, $x, $n, $tipo, $ref);
		if (isset($c['error'])) { return $c; }
		$c['tipo'] = $tipo;
		$c['n'] = $n;
		$c['id'] = $tipo === 'producto' ? $ref['idproducto_stock'] : (isset($ref['id']) ? $ref['id'] : (isset($porciones[$n]['idporcion']) ? $porciones[$n]['idporcion'] : null));
		$c['texto'] .= $sufijo;
		$res[] = $c;
	}
	return array('insumos' => $insumos, 'porciones' => $porciones, 'lineas' => $res, 'avisos' => $avisos);
}
