<?php
// Asistente IA - accion reglas_carta: Configuraciones > REGLAS DE LA CARTA: agrega o quita una regla "en esta categoria,
// la seccion X sale con la seccion Y" (app/page/x-configuraciones/x-configuraciones.html: xAddRegla -> ManejoBD_IUD
// tb=regla_carta; la x -> log.php op 103 estado = 1; lista: log.php op 4). Contrato: plan del asistente, "Contrato de una accion".
// El POS lee las reglas de la copia del login (::app3_woDUS): refrescar 'sistema'.
// listar_categorias es copia de categorias_carta.php y listar_secciones de costo_adicional.php (deben ser iguales).

$asisRcDiasVer = array('2' => 'Lunes', '3' => 'Martes', '4' => 'Miércoles', '5' => 'Jueves', '6' => 'Viernes', '7' => 'Sábado', '1' => 'Domingo');
$asisCatDiasTxt = function ($v) use ($asisRcDiasVer) {
	$marc = array_flip(array_filter(array_map('trim', explode(',', (string)$v)), function ($x) { return $x !== ''; }));
	$r = array();
	foreach ($asisRcDiasVer as $n => $t) { if (isset($marc[$n])) { $r[] = $t; } }
	if (!$r) { return 'Sin días marcados'; }
	return count($r) === 7 ? 'Todos los días' : implode(', ', $r);
};
$asisCatHorasTxt = function ($ini, $fin) {
	return trim((string)$ini) === '' && trim((string)$fin) === '' ? 'Todo el día' : trim((string)$ini) . ' a ' . trim((string)$fin);
};

$asisRcId = function ($v): int {
	return (is_int($v) || (is_string($v) && ctype_digit(trim($v)))) ? (int)$v : 0;
};

// reglas activas de la sede, en texto (como la tabla de la pantalla)
$asisRcReglas = function ($bd, array $s) {
	asisQ($bd, 'SELECT r.idregla_carta, r.idcategoria, r.idseccion, r.idseccion_detalle,
			c.descripcion AS categoria, s1.descripcion AS seccion, s2.descripcion AS sale_con
		FROM regla_carta r
		JOIN categoria c ON c.idcategoria = r.idcategoria
		JOIN seccion s1 ON s1.idseccion = r.idseccion
		JOIN seccion s2 ON s2.idseccion = r.idseccion_detalle
		WHERE r.idorg = ? AND r.idsede = ? AND r.estado = 0 ORDER BY c.descripcion, s1.descripcion', array((int)$s['idorg'], (int)$s['idsede']));
	return $bd->fetchAll();
};

$armar = function ($bd, array $s, array $datos) use ($asisRcId, $asisRcReglas) {
	$err = function ($m) { return array('errores' => array($m)); };
	$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
	$op = isset($datos['operacion']) && is_string($datos['operacion']) ? $datos['operacion'] : '';

	if ($op === 'quitar') {
		$id = $asisRcId(isset($datos['idregla_carta']) ? $datos['idregla_carta'] : null);
		$regla = null;
		foreach ($asisRcReglas($bd, $s) as $r) { if ((int)$r['idregla_carta'] === $id) { $regla = $r; } }
		if ($regla === null) { return $err('No encontré esa regla en tu local. Usa listar_reglas_carta.'); }
		return array('datos' => array('operacion' => 'quitar', 'idregla_carta' => $id), 'plan' => array('id' => $id),
			'vista_previa' => array('titulo' => 'Quitar regla de la carta',
				'filas' => array(array('Regla', "{$regla['categoria']}: {$regla['seccion']} sale con {$regla['sale_con']} → se quita")),
				'avisos' => array(), 'campos' => (object)array()));
	}
	if ($op !== 'agregar') { return $err('¿Agregar o quitar una regla de la carta?'); }

	$idc = $asisRcId(isset($datos['idcategoria']) ? $datos['idcategoria'] : null);
	asisQ($bd, 'SELECT descripcion FROM categoria WHERE idcategoria = ? AND idorg = ? AND idsede = ? AND estado = 0', array($idc, $o, $sd));
	$cat = $bd->fetchColumn();
	if ($cat === false || $cat === null) { return $err('No encontré esa categoría en tu local. Usa listar_categorias.'); }
	$secs = array();
	foreach (array('idseccion' => 'Sección', 'idseccion_detalle' => 'Sale con') as $k => $et) {
		$ids = $asisRcId(isset($datos[$k]) ? $datos[$k] : null);
		asisQ($bd, 'SELECT descripcion FROM seccion WHERE idseccion = ? AND idorg = ? AND idsede = ? AND estado = 0', array($ids, $o, $sd));
		$d = $bd->fetchColumn();
		if ($d === false || $d === null) { return $err("No encontré esa sección ($et) en tu local. Usa listar_secciones."); }
		$secs[$k] = array('id' => $ids, 'descripcion' => $d);
	}
	if ($secs['idseccion']['id'] === $secs['idseccion_detalle']['id']) { return $err('La sección y la de "Sale con" deben ser distintas.'); }
	foreach ($asisRcReglas($bd, $s) as $r) {
		if ((int)$r['idcategoria'] === $idc && (int)$r['idseccion'] === $secs['idseccion']['id'] && (int)$r['idseccion_detalle'] === $secs['idseccion_detalle']['id']) {
			return $err('Esa regla ya existe.');
		}
	}
	return array(
		'datos' => array('operacion' => 'agregar', 'idcategoria' => $idc, 'idseccion' => $secs['idseccion']['id'], 'idseccion_detalle' => $secs['idseccion_detalle']['id']),
		'plan' => array('idcategoria' => $idc, 'idseccion' => $secs['idseccion']['id'], 'idseccion_detalle' => $secs['idseccion_detalle']['id']),
		'vista_previa' => array('titulo' => 'Agregar regla de la carta',
			'filas' => array(array('Categoría', $cat), array('Sección', $secs['idseccion']['descripcion']), array('Sale con', $secs['idseccion_detalle']['descripcion'])),
			'avisos' => array(), 'campos' => (object)array())
	);
};

return array(
	'nombre' => 'reglas_carta',
	'descripcion' => 'Reglas de la carta (Configuraciones > REGLAS DE LA CARTA): en una categoría, los productos de una sección "salen con" '
		. 'los de otra (por ejemplo en MENU, ENTRADAS sale con FONDOS). operacion "agregar": idcategoria (listar_categorias), idseccion '
		. 'y idseccion_detalle = "sale con" (listar_secciones; deben ser distintas). operacion "quitar": idregla_carta de listar_reglas_carta.',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'operacion' => array('type' => 'string', 'enum' => array('agregar', 'quitar')),
			'idcategoria' => array('type' => 'integer', 'description' => 'agregar: de listar_categorias'),
			'idseccion' => array('type' => 'integer', 'description' => 'agregar: la sección, de listar_secciones'),
			'idseccion_detalle' => array('type' => 'integer', 'description' => 'agregar: la sección con la que sale, de listar_secciones'),
			'idregla_carta' => array('type' => 'integer', 'description' => 'quitar: de listar_reglas_carta')
		),
		'required' => array('operacion')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'C1');
	},
	'consultas' => array(
		'listar_reglas_carta' => array(
			'descripcion' => 'Reglas de la carta de este local: en qué categoría, qué sección sale con cuál.',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) use ($asisRcReglas) {
				return array_map(function ($r) {
					return array('idregla_carta' => (int)$r['idregla_carta'], 'categoria' => $r['categoria'], 'seccion' => $r['seccion'], 'sale_con' => $r['sale_con']);
				}, $asisRcReglas($bd, $s));
			}
		),
		// copia exacta de categorias_carta.php
		'listar_categorias' => array(
			'descripcion' => 'Categorías de la carta de este local (Carta, Menú, Desayunos...), con su horario y días.',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) use ($asisCatDiasTxt, $asisCatHorasTxt) {
				asisQ($bd, 'SELECT idcategoria, descripcion, hora_ini, hora_fin, dia_disponible, visible_cliente FROM categoria
					WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY idcategoria', array((int)$s['idorg'], (int)$s['idsede']));
				return array_map(function ($f) use ($asisCatDiasTxt, $asisCatHorasTxt) {
					return array('idcategoria' => (int)$f['idcategoria'], 'descripcion' => $f['descripcion'],
						'horario' => $asisCatHorasTxt($f['hora_ini'], $f['hora_fin']), 'dias' => $asisCatDiasTxt($f['dia_disponible']),
						'visible_cliente' => (string)$f['visible_cliente'] !== '0');
				}, $bd->fetchAll());
			}
		),
		// copia exacta de costo_adicional.php
		'listar_secciones' => array(
			'descripcion' => 'Secciones de la carta de este local (Entradas, Fondos, Bebidas...).',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) {
				asisQ($bd, 'SELECT idseccion, descripcion FROM seccion WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY sec_orden, idseccion',
					array((int)$s['idorg'], (int)$s['idsede']));
				return array_map(function ($f) { return array('idseccion' => (int)$f['idseccion'], 'descripcion' => $f['descripcion']); }, $bd->fetchAll());
			}
		)
	),
	'validar' => function ($bd, array $s, array $datos) use ($armar) {
		$r = $armar($bd, $s, $datos);
		if (isset($r['errores'])) { return array('errores' => $r['errores']); }
		return array('datos' => $r['datos'], 'vista_previa' => $r['vista_previa']);
	},
	'ejecutar' => function ($bd, array $s, array $datos, array $extra) use ($armar) {
		$r = $armar($bd, $s, $datos);
		if (isset($r['errores'])) { throw new AsisError($r['errores'][0]); }
		$p = $r['plan'];
		$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
		if ($datos['operacion'] === 'agregar') {
			asisQ($bd, 'INSERT INTO regla_carta (idorg, idsede, idcategoria, idseccion, idseccion_detalle, estado) VALUES (?, ?, ?, ?, ?, 0)',
				array($o, $sd, $p['idcategoria'], $p['idseccion'], $p['idseccion_detalle']));
		} else {
			asisQ($bd, 'UPDATE regla_carta SET estado = 1 WHERE idregla_carta = ? AND idorg = ? AND idsede = ?', array($p['id'], $o, $sd));
		}
		return array('texto' => 'Listo. Recarga la página (F5) para que se aplique.', 'refrescar' => 'sistema');
	}
);
