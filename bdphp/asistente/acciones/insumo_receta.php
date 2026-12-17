<?php
// Asistente IA - accion insumo_receta: configura un producto de almacen "para recetas" como la ficha del producto
// (app/page/x-producto-almacen/x-producto-almacen-detalle.html): para_receta, unidad kardex, cuanto trae cada unidad,
// unidad de receta y factor_conversion = cantidad x kardex.base / conversion.base. Luego costo_conversion
// (app/services/producto/producto-service.php) y recalcula las recetas que ya lo usan (log_compras.php producto-recetas-sync).
// Helpers en _receta.php.
require_once __DIR__ . '/../_receta.php';

$irArmar = function ($bd, array $s, array $datos) {
	$err = function ($m) { return array('errores' => array($m)); };
	$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
	$id = recEntero(isset($datos['idproducto']) ? $datos['idproducto'] : null);
	$p = null;
	if ($id !== null) {
		asisQ($bd, 'SELECT p.idproducto, p.descripcion, p.para_receta, p.idunidad_kardex, p.idunidad_conversion, p.cantidad_presentacion + 0 AS cant,
				p.factor_conversion + 0 AS factor, uk.abreviatura AS abrk, uc.abreviatura AS abrc,
				(SELECT COUNT(*) FROM log_producto_central lc WHERE lc.idproducto = p.idproducto) AS central
			FROM producto p
			LEFT JOIN unidad_medida uk ON uk.idunidad_medida = p.idunidad_kardex
			LEFT JOIN unidad_medida uc ON uc.idunidad_medida = p.idunidad_conversion
			WHERE p.idproducto = ? AND p.idorg = ? AND p.idsede = ? AND p.estado = 0', array($id, $o, $sd));
		$r = $bd->fetchAll();
		if ($r) { $p = $r[0]; }
	}
	if ($p === null) { return $err('No encontré ese insumo en tu local. Usa listar_insumos.'); }
	$usar = isset($datos['usar_en_recetas']) ? $datos['usar_en_recetas'] : true;
	$usar = !($usar === false || $usar === 0 || $usar === '0' || (is_string($usar) && in_array(strtolower(trim($usar)), array('false', 'no'), true)));

	// lineas de receta (platos y subrecetas) que hoy lo usan
	asisQ($bd, "SELECT COUNT(*) FROM item_ingrediente ii JOIN producto_stock ps ON ps.idproducto_stock = ii.idproducto_stock
		JOIN item i ON i.iditem = ii.iditem AND i.idsede = ? AND i.estado = 0
		WHERE ps.idproducto = ? AND ii.estado = 0 AND ii.viene_de = '2'", array($sd, (int)$p['idproducto']));
	$usos = (int)$bd->fetchColumn();
	// subrecetas: recAplicarConfig tambien las reescribe. Desde las subrecetas de la sede (subreceta_ingrediente no tiene
	// indices fuera de la PK: asi el recorrido queda acotado a las lineas de esas subrecetas)
	asisQ($bd, "SELECT COUNT(*) FROM subreceta s
		JOIN subreceta_ingrediente si ON si.idsubreceta = s.idsubreceta AND si.estado = 0 AND si.viene_de = '2'
		JOIN producto_stock ps ON ps.idproducto_stock = si.idproducto_stock AND ps.idproducto = ?
		WHERE s.idorg = ? AND s.idsede = ? AND s.estado = 0", array((int)$p['idproducto'], $o, $sd));
	$usos += (int)$bd->fetchColumn();
	$antes = $p['para_receta'] === '1'
		? array('Sí', recNum($p['cant']) . ' ' . $p['abrk'], (string)$p['abrc'])
		: array('No', '—', '—');
	$nombre = $p['descripcion'];

	if (!$usar) {
		if ($p['para_receta'] !== '1') { return $err('Eso ya está así.'); }
		if ($usos > 0) { return $err("$nombre está en $usos " . ($usos === 1 ? 'receta' : 'recetas') . '. Quítalo de esas recetas primero.'); }
		return array('datos' => array('idproducto' => (int)$p['idproducto'], 'usar_en_recetas' => false), 'plan' => array('p' => $p, 'cfg' => null),
			'vista_previa' => array('titulo' => 'Insumo para recetas', 'filas' => array(array('Insumo', $nombre), array('Para recetas', 'Sí → No')),
				'avisos' => array(), 'campos' => (object)array()));
	}

	$cfg = recConfigReceta($bd, $s, $datos);
	if (isset($cfg['error'])) { return $err($cfg['error']); }
	$cambiaUnd = (int)$p['idunidad_kardex'] !== $cfg['k']['id'] || (int)$p['idunidad_conversion'] !== $cfg['c']['id'];
	if ($p['para_receta'] === '1' && !$cambiaUnd && abs((float)$p['cant'] - $cfg['cant']) < 0.00005) { return $err('Eso ya está así.'); }
	// como la ficha: con recetas no se cambian las unidades
	// (si hoy no es para recetas, esas lineas estan en UND y la sincronizacion las dividiria por el factor)
	if ($usos > 0 && ($p['para_receta'] !== '1' || $cambiaUnd)) {
		return $err("$nombre está en $usos " . ($usos === 1 ? 'receta' : 'recetas') . ': quítalo de esas recetas antes de cambiar la unidad.');
	}
	// trigger trg_log_producto_heredados: la unidad kardex de un producto de la central no se cambia en el local
	if ((int)$p['central'] > 0 && (int)$p['idunidad_kardex'] !== $cfg['k']['id']) {
		return $err("$nombre lo maneja la central de tu cadena: su unidad de compra se cambia desde Logística.");
	}

	$filas = array(
		array('Insumo', $nombre),
		array('Para recetas', $antes[0] . ' → Sí'),
		array('Cada unidad trae', $antes[1] . ' → ' . recNum($cfg['cant']) . ' ' . $cfg['k']['abrev']),
		array('Unidad en recetas', $antes[2] . ' → ' . $cfg['c']['abrev'])
	);
	$ejemplo = "1 $nombre = " . recNum($cfg['factor'], 5) . " {$cfg['c']['abrev']}; en recetas se usará en {$cfg['c']['abrev']}.";
	$avisos = array($ejemplo);
	if ($usos > 0) { $avisos[] = "Se recalculan las $usos líneas de receta que ya lo usan."; }
	return array(
		'datos' => array('idproducto' => (int)$p['idproducto'], 'usar_en_recetas' => true, 'und_kardex' => $cfg['k']['abrev'],
			'cantidad_presentacion' => recNum($cfg['cant']), 'und_conversion' => $cfg['c']['abrev']),
		'plan' => array('p' => $p, 'cfg' => $cfg),
		'vista_previa' => array('titulo' => 'Insumo para recetas', 'filas' => $filas, 'avisos' => $avisos, 'campos' => (object)array())
	);
};

return array(
	'nombre' => 'insumo_receta',
	'descripcion' => 'Configura un insumo (producto de almacén) para usarlo en recetas por peso o volumen. Pide: el insumo (usa '
		. 'listar_insumos), la unidad de compra (und_kardex), cuánto trae cada unidad (cantidad_presentacion) y la unidad en que se usa '
		. 'en las recetas (und_conversion), por ejemplo una bolsa de arroz de 5 KG que se usa en GR: und_kardex KG, cantidad_presentacion 5, '
		. 'und_conversion GR. Las dos unidades deben ser del mismo tipo (peso o volumen; usa listar_unidades). Los insumos por unidad '
		. '(pan, huevo, pollo entero) NO se configuran: en las recetas van en UND. usar_en_recetas false lo desactiva.',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'idproducto' => array('type' => 'integer', 'description' => 'De listar_insumos'),
			'usar_en_recetas' => array('type' => 'boolean', 'description' => 'true (por defecto) o false para desactivarlo'),
			'und_kardex' => array('type' => 'string', 'description' => 'Unidad de compra: KG, LT, GR, ML... (listar_unidades)'),
			'cantidad_presentacion' => array('type' => array('number', 'string'), 'description' => 'Cuánto trae cada unidad, en und_kardex'),
			'und_conversion' => array('type' => 'string', 'description' => 'Unidad en recetas: GR o ML casi siempre')
		),
		'required' => array('idproducto')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'B5');
	},
	'consultas' => array(
		'listar_unidades' => array(
			'descripcion' => 'Unidades de medida para recetas (nombre, abreviatura y tipo: peso o volumen).',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) {
				return array_map(function ($u) { return array('nombre' => $u['unidad'], 'abreviatura' => $u['abrev'], 'tipo' => $u['tipo']); },
					recUnidades($bd, $s));
			}
		),
		'listar_insumos' => array(
			'descripcion' => 'Insumos de los almacenes de este local (máximo 60): stock, unidad de compra, si es para recetas, unidad de '
				. 'receta (UND si no) y costo por unidad de receta. buscar filtra por nombre.',
			'esquema' => array('type' => 'object', 'properties' => array('buscar' => array('type' => 'string'))),
			'fn' => function ($bd, array $s, array $args) {
				$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
				$t = isset($args['buscar']) && is_string($args['buscar']) ? trim($args['buscar']) : '';
				$like = '%' . addcslashes(mb_substr($t, 0, 80, 'UTF-8'), '%_\\') . '%';
				asisQ($bd, 'SELECT ps.idproducto_stock FROM producto_stock ps
					JOIN almacen a ON a.idalmacen = ps.idalmacen AND a.idorg = ? AND a.idsede = ? AND a.estado = 0
					JOIN producto p ON p.idproducto = ps.idproducto AND p.idorg = ? AND p.idsede = ? AND p.estado = 0
					WHERE ps.estado = 0 AND p.descripcion LIKE ? ORDER BY p.descripcion, a.descripcion LIMIT 60', array($o, $sd, $o, $sd, $like));
				$r = array();
				foreach (array_map(function ($f) { return (int)$f['idproducto_stock']; }, $bd->fetchAll()) as $idps) {
					$i = recInsumoInfo($bd, $s, $idps);
					if ($i === null) { continue; }
					$r[] = array('idproducto' => $i['idproducto'], 'idproducto_stock' => $idps, 'nombre' => $i['nombre'], 'almacen' => $i['almacen'],
						'stock' => $i['stock'], 'und_kardex' => $i['und_kardex'], 'para_recetas' => $i['receta'], 'und_receta' => $i['und'],
						'costo_por_und_receta' => round($i['costo_und'], 4));
				}
				return $r;
			}
		)
	),
	'validar' => function ($bd, array $s, array $datos) use ($irArmar) {
		$r = $irArmar($bd, $s, $datos);
		if (isset($r['errores'])) { return array('errores' => $r['errores']); }
		return array('datos' => $r['datos'], 'vista_previa' => $r['vista_previa']);
	},
	'ejecutar' => function ($bd, array $s, array $datos, array $extra) use ($irArmar) {
		$r = $irArmar($bd, $s, $datos);
		if (isset($r['errores'])) { throw new AsisError($r['errores'][0]); }
		$p = $r['plan'];
		$n = recAplicarConfig($bd, $s, (int)$p['p']['idproducto'], $p['cfg']);
		$nombre = $p['p']['descripcion'];
		if ($p['cfg'] === null) { return array('texto' => "Listo. $nombre ya no se usa en recetas por peso o volumen.", 'refrescar' => 'almacen'); }
		return array('texto' => "Listo. $nombre se usará en recetas en {$p['cfg']['c']['abrev']}" . ($n > 0 ? " ($n líneas de receta recalculadas)." : '.'),
			'refrescar' => 'almacen');
	}
);
