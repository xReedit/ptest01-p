<?php
// Asistente IA - accion porciones: agregar / vincular (de que insumo sale) / quitar porciones del local.
// Crear como log_009.php op 134 (sp_insertar_porcion_con_codigo); el vinculo escribe la conversion para mostrar
// (porcion_unidad_conversion, op 122) y el rendimiento para el costo (costeo_porcion_rendimiento). Quitar = estado 1.
// Helpers en _receta.php y _receta_porcion.php. Contrato: plan del asistente, "Contrato de una accion".
require_once __DIR__ . '/../_receta_porcion.php';
require_once __DIR__ . '/../_receta_lineas.php';

$porArmar = function ($bd, array $s, array $datos) {
	$err = function ($m) { return array('errores' => array($m)); };
	$op = isset($datos['operacion']) && is_string($datos['operacion']) ? strtolower(trim($datos['operacion'])) : '';
	if (!in_array($op, array('agregar', 'vincular', 'quitar'), true)) { return $err('¿Qué hago: agregar, vincular o quitar la porción?'); }

	$por = null;
	if ($op !== 'agregar') {
		$id = recEntero(isset($datos['idporcion']) ? $datos['idporcion'] : null);
		$por = $id !== null ? recPorcionInfo($bd, $s, $id) : null;
		if ($por === null) { return $err('No encontré esa porción en tu local. Usa listar_porciones.'); }
	}

	if ($op === 'quitar') {
		$usos = recPorcionUsos($bd, $s, $por['idporcion']);
		$partes = array();
		foreach (array('platos' => array('plato', 'platos'), 'subrecetas' => array('subreceta', 'subrecetas'),
			'opciones' => array('opción de plato', 'opciones de platos')) as $k => $pal) {
			$n = count($usos[$k]);
			if ($n === 0) { continue; }
			$partes[] = "$n " . $pal[$n === 1 ? 0 : 1] . ' (' . implode(', ', array_slice($usos[$k], 0, 3)) . ($n > 3 ? '…' : '') . ')';
		}
		if ($partes) {
			$solo = count($partes) === 1 && $usos['platos'];
			return $err('Se usa en ' . implode(' y en ', $partes) . ($solo ? '. Quítala de esas recetas primero.' : '. Quítala de ahí primero.'));
		}
		$avisos = $por['stock'] != 0 ? array('Tenía ' . recNum($por['stock'], 2) . ' en stock; ese stock se pierde.') : array();
		return array('datos' => array('operacion' => 'quitar', 'idporcion' => $por['idporcion']),
			'plan' => array('op' => 'quitar', 'por' => $por),
			'vista_previa' => array('titulo' => 'Quitar porción', 'filas' => array(array('Porción', $por['nombre'])),
				'avisos' => $avisos, 'campos' => (object)array()));
	}

	$nombre = $por !== null ? $por['nombre'] : null;
	if ($op === 'agregar') {
		$n = recPorcionNombre(isset($datos['descripcion']) ? $datos['descripcion'] : '');
		if (isset($n['error'])) { return $err($n['error']); }
		$nombre = $n['nombre'];
		if (recPorcionPorNombre($bd, $s, $nombre) !== null) {
			return $err("Ya existe $nombre. Para decir de qué insumo sale, usa vincular.");
		}
	}

	$de = isset($datos['de']) && is_array($datos['de']) && $datos['de'] ? $datos['de'] : null;
	if ($op === 'vincular' && $de === null) { return $err('¿De qué insumo sale y cuántas salen? Usa listar_insumos.'); }
	$ins = null; $calc = null; $nuevo = null;
	if ($de !== null && isset($de['insumo_nuevo'])) {
		// el insumo aun no existe en el almacen: se crea en la misma tarjeta (stock 0), como en armar_receta
		if ((int)$s['rol'] !== 1 && !asisTieneAcc((string)$s['acc'], 'B5')) { return $err('Crear el insumo necesita el acceso Almacén y Producto.'); }
		$nuevo = recLineaInsumoNuevo($bd, $s, $de['insumo_nuevo'], 1);
		if (isset($nuevo['error'])) { return $err(preg_replace('/^Línea 1: /u', '', $nuevo['error'])); }
		$ins = $nuevo['info'];
	} elseif ($de !== null) {
		$ins = recPorcionDeInsumo($bd, $s, $de);
		if ($ins === null) { return $err('No encontré ese insumo en tu local. Usa listar_insumos.'); }
	}
	if ($ins !== null) {
		$calc = recPorcionDeCalc($bd, $s, $de, $ins, $nombre);
		if (isset($calc['error'])) { return $err($calc['error']); }
	}

	$antes = ($por !== null && $por['insumo'] !== null)
		? '1 ' . $por['insumo']['nombre'] . ' = ' . recNum(round(1 / $por['cpp'], 4)) . ' ' . $nombre : 'No sale de ningún insumo';
	if ($op === 'vincular' && $por['insumo'] !== null && $por['insumo']['idproducto_stock'] === $ins['idproducto_stock']
		&& abs($por['cpp'] - $calc['rend']) < 0.0000005) {
		return $err('Eso ya está así.');
	}

	$filas = array(array('Porción', $nombre . ($op === 'agregar' ? ' (nueva)' : '')));
	if ($calc !== null) {
		$filas[] = array('Sale de', $op === 'vincular' ? $antes . ' → ' . $calc['texto'] : $calc['texto']);
		if ($calc['costo'] !== null) { $filas[] = array('Costo por porción', '≈ ' . recSoles($calc['costo'])); }
	}
	$avisos = array();
	if ($nuevo !== null && !$nuevo['existe']) {
		$filas[] = array('Insumo nuevo', $nuevo['nombre'] . ' (stock 0, costo ' . recSoles($nuevo['costo']) . ' por ' . $ins['und_kardex'] . ')');
	}
	if ($nuevo !== null && $nuevo['aviso'] !== null) { $avisos[] = rtrim($nuevo['aviso'], '.') . '.'; }
	if ($op === 'agregar' && $calc === null) { $avisos[] = 'Sin decir de qué insumo sale, no se puede porcionar ni calcular su costo.'; }
	$norm = array('operacion' => $op);
	if ($op === 'agregar') { $norm['descripcion'] = $nombre; } else { $norm['idporcion'] = $por['idporcion']; }
	if ($de !== null) { $norm['de'] = $de; }
	// stock inicial de lo que se crea: se escribe en la tarjeta (opcional)
	$campos = array();
	// porción nueva de insumo nuevo: solo el stock en porciones (los dos contaban el mismo producto dos veces)
	if ($nuevo !== null && !$nuevo['existe'] && $op !== 'agregar') { $campos['stock_i'] = recCampoStock($nuevo['nombre'], $ins['und_kardex']); }
	if ($op === 'agregar') { $campos['stock_p'] = recCampoStock($nombre, 'porciones'); }
	return array('datos' => $norm, 'plan' => array('op' => $op, 'por' => $por, 'nombre' => $nombre, 'ins' => $ins, 'calc' => $calc, 'nuevo' => $nuevo),
		'vista_previa' => array('titulo' => $op === 'agregar' ? 'Agregar porción' : 'Vincular porción a un insumo',
			'filas' => $filas, 'avisos' => $avisos, 'campos' => $campos ? $campos : (object)array()));
};

return array(
	'nombre' => 'porciones',
	'descripcion' => 'Porciones del local (la unidad que descuenta stock al vender un plato). REGLA: la porción es la unidad más chica '
		. 'en que se vende o se sirve. Ejemplo pollo a la brasa: porción OCTAVO, 1 POLLO = 8 OCTAVO (de {idproducto_stock, salen: 8}); '
		. 'el plato 1/4 de pollo usa 2 OCTAVO. Si un producto se vende en varias presentaciones (6 alitas, combo de 10 alitas), la '
		. 'porción es la UNIDAD (1 ALITA) y cada receta usa 6 o 10: antes de crear una porción PREGUNTA si hay otras presentaciones. '
		. 'Carnes y proteínas (lomo, pollo, pechuga, pescado, chuleta) se compran por kilo y se cortan: van como porción (LOMO 200GR de '
		. 'LOMO DE RES en KG; 3 KG = 15 porciones), no como insumo directo en la receta. '
		. 'El nombre se guarda con PORCION delante (PORCION LOMO 200GR): manda solo LOMO 200GR. La tarjeta trae recuadros para el stock '
		. 'inicial; no lo preguntes en el chat. Si piden ayuda con recetas, recuerda que pueden subir su receta en Excel, foto o PDF con el clip. '
		. 'Antes de crear, busca si ya existe con listar_porciones y el insumo con listar_insumos; no crees duplicados por mayúsculas o plurales. '
		. 'operacion "agregar": descripcion y, opcional, de = {idproducto_stock, salen} (cuántas porciones salen de 1 unidad del insumo) o '
		. '{idproducto_stock, peso, unidad} (peso de una porción, por ejemplo 200 GR de LOMO; el insumo debe estar configurado con insumo_receta). '
		. '"vincular": idporcion existente + de. "quitar": idporcion (no se puede si está en recetas). '
		. 'Si el insumo NO existe en el almacén, no preguntes si crearlo: se crea en la misma tarjeta (insumo_nuevo) con almacén = el principal (si hay uno solo, ese; si no, el primero que no es bodega) y familia = la que corresponda o una nueva (CARNES, VERDURAS, INSUMOS). Pero ANTES de proponer, pregunta en un solo mensaje cómo lo compra y a qué precio (por ejemplo: "¿Cómo compras la PECHUGA y a cuánto? Por ejemplo: por KG a S/ 18"): con eso pones und_compra (KG, UND, LT...) y costo_unitario (precio de 1 unidad de compra). Si se compra por KG y se sirve por unidad (5 ostras), und_compra es KG y la porción usa salen (cuántas unidades trae 1 KG). Si no sabe el precio, omítelo (va en 0 con aviso). '
		. 'Para crearlo usa de = {insumo_nuevo: {nombre, idalmacen, idproducto_familia o familia_nueva, und_compra (KG, UND, LT...), costo_unitario (de 1 unidad kardex, opcional; nunca lo inventes), '
		. 'receta: {und_kardex, cantidad_presentacion, und_conversion}}, salen o peso+unidad}: la porción por peso exige receta '
		. '(por ejemplo LOMO: und_kardex KG, cantidad_presentacion 1, und_conversion GR). Sin insumo, la porción se crea sola y se vincula luego con "vincular".',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'operacion' => array('type' => 'string', 'enum' => array('agregar', 'vincular', 'quitar')),
			'descripcion' => array('type' => 'string', 'description' => 'Nombre de la porción nueva (máximo 50), por ejemplo OCTAVO'),
			'idporcion' => array('type' => 'integer', 'description' => 'De listar_porciones (vincular o quitar)'),
			'de' => array('type' => 'object', 'description' => 'De qué insumo sale', 'properties' => array(
				'idproducto_stock' => array('type' => 'integer', 'description' => 'De listar_insumos'),
				'salen' => array('type' => array('number', 'string'), 'description' => 'Porciones que salen de 1 unidad del insumo (pollo -> 8)'),
				'peso' => array('type' => array('number', 'string'), 'description' => 'Peso de una porción (en vez de salen)'),
				'unidad' => array('type' => 'string', 'description' => 'Unidad del peso: GR, KG, ML...'),
				'insumo_nuevo' => array('type' => 'object', 'description' => 'Si el insumo no existe: se crea en el almacén (en vez de idproducto_stock)',
					'properties' => array(
						'nombre' => array('type' => 'string'), 'idalmacen' => array('type' => 'integer'),
						'idproducto_familia' => array('type' => 'string'), 'familia_nueva' => array('type' => 'string'),
						'costo_unitario' => array('type' => array('number', 'string'), 'description' => 'Costo de 1 unidad de compra (1 KG, 1 UND...)'),
						'und_compra' => array('type' => 'string', 'description' => 'Cómo se compra: KG, UND, LT... (obligatorio; si no lo sabes, pregúntalo antes de proponer)'),
						'receta' => array('type' => 'object', 'properties' => array(
							'und_kardex' => array('type' => 'string'), 'cantidad_presentacion' => array('type' => array('number', 'string')),
							'und_conversion' => array('type' => 'string')))
					), 'required' => array('nombre', 'und_compra'))
			))
		),
		'required' => array('operacion')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'B12');
	},
	'consultas' => array(
		'listar_porciones' => array(
			'descripcion' => 'Porciones de este local: stock, de qué insumo salen y cuántas salen de 1 unidad del insumo.',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) {
				asisQ($bd, 'SELECT po.idporcion, po.descripcion, po.stock + 0 AS stock, p.descripcion AS insumo, r.cantidad_por_porcion + 0 AS cpp
					FROM porcion po
					LEFT JOIN costeo_porcion_rendimiento r ON r.idporcion = po.idporcion
					LEFT JOIN producto_stock ps ON ps.idproducto_stock = r.idproducto_stock
					LEFT JOIN producto p ON p.idproducto = ps.idproducto AND p.idsede = po.idsede
					WHERE po.idorg = ? AND po.idsede = ? AND po.estado = 0 ORDER BY po.descripcion LIMIT 200',
					array((int)$s['idorg'], (int)$s['idsede']));
				$r = array();
				foreach ($bd->fetchAll() as $f) {
					$con = $f['insumo'] !== null && (float)$f['cpp'] > 0;
					$r[] = array('idporcion' => (int)$f['idporcion'], 'nombre' => $f['descripcion'], 'stock' => (float)$f['stock'],
						'sale_de' => $con ? $f['insumo'] : null, 'salen' => $con ? round(1 / (float)$f['cpp'], 4) : null);
				}
				return $r;
			}
		)
	),
	'validar' => function ($bd, array $s, array $datos) use ($porArmar) {
		$r = $porArmar($bd, $s, $datos);
		if (isset($r['errores'])) { return array('errores' => $r['errores']); }
		return array('datos' => $r['datos'], 'vista_previa' => $r['vista_previa']);
	},
	'ejecutar' => function ($bd, array $s, array $datos, array $extra) use ($porArmar) {
		$r = $porArmar($bd, $s, $datos);
		if (isset($r['errores'])) { throw new AsisError($r['errores'][0]); }
		$p = $r['plan'];
		if ($p['op'] === 'quitar') {
			asisQ($bd, 'UPDATE porcion SET estado = 1 WHERE idporcion = ? AND idsede = ?', array($p['por']['idporcion'], (int)$s['idsede']));
			return array('texto' => "Listo. Se quitó {$p['por']['nombre']}.", 'refrescar' => 'almacen');
		}
		$x = $p['nuevo'];
		$stI = $x !== null && !$x['existe'] && $p['op'] !== 'agregar' ? recStockInicial($extra, 'stock_i', $x['nombre']) : null;
		$stP = $p['op'] === 'agregar' ? recStockInicial($extra, 'stock_p', $p['nombre']) : null;
		$idporcion = $p['op'] === 'agregar' ? recPorcionCrear($bd, $s, $p['nombre']) : $p['por']['idporcion'];
		if ($stP !== null) { recPorcionStockInicial($bd, $s, $idporcion, $stP); }
		if ($p['calc'] !== null) {
			$ins = $p['ins'];
			if ($x !== null && $x['existe'] && $ins['idproducto_stock'] === null) {
				$ins['idproducto_stock'] = recStockAsegurar($bd, $x['idproducto'], $x['idalmacen']);
			} elseif ($x !== null && !$x['existe']) {
				$idf = $x['idfamilia'] !== null ? $x['idfamilia'] : recFamiliaCrear($bd, $s, $x['familia_nueva']);
				$ins = array_merge($ins, recInsumoCrear($bd, $s, array('nombre' => $x['nombre'], 'idalmacen' => $x['idalmacen'],
					'idfamilia' => $idf, 'costo' => $x['costo'], 'cfg' => $x['cfg'])));
				if ($stI !== null) { recIngresoAlmacen($bd, $s, $x['idalmacen'], $ins['idproducto'], $stI); }
			}
			recPorcionVincular($bd, $s, $idporcion, $ins, $p['calc']);
			costeoRecalcularSeguro($bd, (int)$s['idsede'], 'asistente');
		}
		$texto = $p['op'] === 'agregar' ? "Listo. Se creó {$p['nombre']}" : "Listo. {$p['nombre']} quedó vinculada";
		return array('texto' => $texto . ($p['calc'] !== null ? ': ' . $p['calc']['texto'] . '.' : '.') . recPorcionComoSube($bd, $s, array($idporcion)),
			'refrescar' => 'almacen');
	}
);
