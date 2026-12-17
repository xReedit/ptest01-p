<?php
// Asistente IA - accion categorias_carta: Configuraciones > CATEGORIAS (CARTA): agregar, cambiar o quitar una categoria
// (app/page/x-configuraciones/x-configuraciones.html: xGuardarCategoria -> ManejoBD_IUD tb=categoria; la x -> log.php
// op 103 estado = 1). Contrato: plan del asistente, "Contrato de una accion".
// dia_disponible: "2,3,4,5,6,7,1," (lunes=2 ... sabado=7, domingo=1) con coma final, en orden lunes -> domingo.
// hora_ini/hora_fin: "HH:MM" 24 h; las dos vacias = todo el dia (el legacy no valida; aqui si).
// El POS lee las categorias de la copia del login (::app3_woDUS): refrescar 'sistema'.

$asisCatDias = array('lunes' => '2', 'martes' => '3', 'miercoles' => '4', 'jueves' => '5', 'viernes' => '6', 'sabado' => '7', 'domingo' => '1');
$asisCatDiasVer = array('2' => 'Lunes', '3' => 'Martes', '4' => 'Miércoles', '5' => 'Jueves', '6' => 'Viernes', '7' => 'Sábado', '1' => 'Domingo');

// "2,3,4,5,6,7,1," -> "Todos los días" | "Lunes, Martes" | "Sin días marcados"
$asisCatDiasTxt = function ($v) use ($asisCatDiasVer) {
	$marc = array_flip(array_filter(array_map('trim', explode(',', (string)$v)), function ($x) { return $x !== ''; }));
	$r = array();
	foreach ($asisCatDiasVer as $n => $t) { if (isset($marc[$n])) { $r[] = $t; } }
	if (!$r) { return 'Sin días marcados'; }
	return count($r) === 7 ? 'Todos los días' : implode(', ', $r);
};
$asisCatHorasTxt = function ($ini, $fin) {
	return trim((string)$ini) === '' && trim((string)$fin) === '' ? 'Todo el día' : trim((string)$ini) . ' a ' . trim((string)$fin);
};

// categoria activa de la sede o null
$asisCatBuscar = function ($bd, array $s, $id) {
	if (!(is_int($id) || (is_string($id) && ctype_digit(trim($id)))) || (int)$id <= 0) { return null; }
	asisQ($bd, 'SELECT idcategoria, descripcion, detalle, hora_ini, hora_fin, dia_disponible, visible_cliente, accesible_mozo
		FROM categoria WHERE idcategoria = ? AND idorg = ? AND idsede = ? AND estado = 0', array((int)$id, (int)$s['idorg'], (int)$s['idsede']));
	$r = $bd->fetchAll();
	return $r ? $r[0] : null;
};

// "9:00" -> "09:00"; '' -> ''; invalida -> null
$asisCatHora = function ($v) {
	if (!is_string($v)) { return null; }
	$v = trim($v);
	if ($v === '') { return ''; }
	return preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $v, $m) ? sprintf('%02d:%s', (int)$m[1], $m[2]) : null;
};

$asisCatSiNo = function ($v) {
	$t = is_string($v) ? strtolower(trim($v)) : $v;
	if ($t === true || $t === 1 || $t === 'si' || $t === 'sí' || $t === '1' || $t === 'true') { return '1'; }
	if ($t === false || $t === 0 || $t === 'no' || $t === '0' || $t === 'false') { return '0'; }
	return null;
};

// campos pedidos -> valores de columna (solo los que vienen) o array('error' => ...)
$asisCatValores = function (array $datos) use ($asisCatDias, $asisCatHora, $asisCatSiNo) {
	$v = array();
	$txt = function ($k) use ($datos) { return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string)$datos[$k])), 'UTF-8'); };
	$hay = function ($k) use ($datos) { return array_key_exists($k, $datos) && $datos[$k] !== null; };
	if ($hay('descripcion')) {
		if (!is_string($datos['descripcion']) || $txt('descripcion') === '') { return array('error' => 'Falta el nombre de la categoría.'); }
		if (asisTextoSeguro($txt('descripcion')) === null) { return array('error' => 'Nombre: sin los signos < > " `.'); }
		$v['descripcion'] = $txt('descripcion');
		if (mb_strlen($v['descripcion'], 'UTF-8') > 80) { return array('error' => 'El nombre es muy largo (máximo 80 letras).'); }
	}
	if ($hay('detalle')) {
		if (!is_string($datos['detalle'])) { return array('error' => 'Escribe el detalle.'); }
		if (asisTextoSeguro($txt('detalle')) === null) { return array('error' => 'Detalle: sin los signos < > " `.'); }
		$v['detalle'] = $txt('detalle');
		if (mb_strlen($v['detalle'], 'UTF-8') > 100) { return array('error' => 'El detalle es muy largo (máximo 100 letras).'); }
	}
	foreach (array('hora_inicio' => 'hora_ini', 'hora_fin' => 'hora_fin') as $k => $col) {
		if (!$hay($k)) { continue; }
		$h = $asisCatHora($datos[$k]);
		if ($h === null) { return array('error' => 'La hora va en formato 24 horas, por ejemplo 18:00.'); }
		$v[$col] = $h;
	}
	if ($hay('dias')) {
		$pedidos = array();
		$lista = is_array($datos['dias']) ? $datos['dias'] : array($datos['dias']);
		if (count($lista) > 7) { return array('error' => 'Los días van de lunes a domingo, cada uno una vez.'); }
		foreach ($lista as $d) {
			$d = is_string($d) ? strtolower(strtr(trim($d), array('é' => 'e', 'á' => 'a', 'É' => 'e', 'Á' => 'a'))) : '';
			if (!isset($asisCatDias[$d])) { return array('error' => 'Los días van de lunes a domingo.'); }
			if (isset($pedidos[$d])) { return array('error' => 'Los días van de lunes a domingo, cada uno una vez.'); }
			$pedidos[$d] = true;
		}
		if (!$pedidos) { return array('error' => 'Marca al menos un día.'); }
		$v['dia_disponible'] = '';
		foreach ($asisCatDias as $d => $n) { if (isset($pedidos[$d])) { $v['dia_disponible'] .= $n . ','; } }
	}
	foreach (array('visible_cliente' => 'Visible para el cliente', 'accesible_mozo' => 'Accesible desde el app de pedidos') as $k => $et) {
		if (!$hay($k)) { continue; }
		$b = $asisCatSiNo($datos[$k]);
		if ($b === null) { return array('error' => "$et: sí o no."); }
		$v[$k] = $b;
	}
	return $v;
};

// otra categoria activa con el mismo nombre en la sede
$asisCatDuplicada = function ($bd, array $s, string $des, int $sin) {
	asisQ($bd, 'SELECT 1 FROM categoria WHERE idorg = ? AND idsede = ? AND estado = 0 AND UPPER(TRIM(descripcion)) = ? AND idcategoria <> ? LIMIT 1',
		array((int)$s['idorg'], (int)$s['idsede'], $des, $sin));
	return (bool)$bd->fetchAll();
};

$asisCatEtiquetas = array('descripcion' => 'Nombre', 'detalle' => 'Detalle', 'horas' => 'Horario', 'dia_disponible' => 'Días',
	'visible_cliente' => 'Visible para el cliente', 'accesible_mozo' => 'Mozos solo cuando está disponible');

// fila -> textos para la vista previa
$asisCatVer = function (array $f) use ($asisCatDiasTxt, $asisCatHorasTxt) {
	return array('descripcion' => $f['descripcion'], 'detalle' => trim((string)$f['detalle']) === '' ? '(vacío)' : $f['detalle'],
		'horas' => $asisCatHorasTxt($f['hora_ini'], $f['hora_fin']), 'dia_disponible' => $asisCatDiasTxt($f['dia_disponible']),
		'visible_cliente' => (string)$f['visible_cliente'] === '0' ? 'No' : 'Sí', 'accesible_mozo' => (string)$f['accesible_mozo'] === '1' ? 'Sí' : 'No');
};

$armar = function ($bd, array $s, array $datos) use ($asisCatBuscar, $asisCatValores, $asisCatDuplicada, $asisCatEtiquetas, $asisCatVer) {
	$err = function ($m) { return array('errores' => array($m)); };
	$op = isset($datos['operacion']) && is_string($datos['operacion']) ? $datos['operacion'] : '';
	if (!in_array($op, array('agregar', 'cambiar', 'quitar'), true)) { return $err('¿Agregar, cambiar o quitar una categoría?'); }

	if ($op === 'quitar') {
		$cat = $asisCatBuscar($bd, $s, isset($datos['idcategoria']) ? $datos['idcategoria'] : null);
		if ($cat === null) { return $err('No encontré esa categoría en tu local. Usa listar_categorias.'); }
		// REGLA: con platos en alguna carta activa de la categoria no se quita
		asisQ($bd, 'SELECT COUNT(*) FROM carta ca JOIN carta_lista cl ON cl.idcarta = ca.idcarta
			WHERE ca.idsede = ? AND ca.idcategoria = ? AND ca.estado = 0 AND cl.estado = 0', array((int)$s['idsede'], (int)$cat['idcategoria']));
		if ((int)$bd->fetchColumn() > 0) { return $err('Esa categoría tiene platos en la carta. Muévelos o quítalos primero.'); }
		asisQ($bd, 'SELECT COUNT(*) FROM regla_carta WHERE idorg = ? AND idsede = ? AND idcategoria = ? AND estado = 0',
			array((int)$s['idorg'], (int)$s['idsede'], (int)$cat['idcategoria']));
		$reglas = (int)$bd->fetchColumn();
		$avisos = array('Deja de verse en la carta.');
		if ($reglas > 0) { $avisos[] = "También se quitan sus reglas de la carta ($reglas)."; }
		return array('datos' => array('operacion' => 'quitar', 'idcategoria' => (int)$cat['idcategoria']),
			'plan' => array('id' => (int)$cat['idcategoria']),
			'vista_previa' => array('titulo' => 'Quitar categoría', 'filas' => array(array('Categoría', $cat['descripcion'] . ' → se quita')),
				'avisos' => $avisos, 'campos' => (object)array()));
	}

	$v = $asisCatValores($datos);
	if (isset($v['error'])) { return $err($v['error']); }
	if ($op === 'agregar') {
		if (!isset($v['descripcion'])) { return $err('Falta el nombre de la categoría.'); }
		$actual = null;
		$final = array_merge(array('detalle' => '', 'hora_ini' => '', 'hora_fin' => '', 'dia_disponible' => '2,3,4,5,6,7,1,',
			'visible_cliente' => '1', 'accesible_mozo' => '0'), $v);
	} else {
		$actual = $asisCatBuscar($bd, $s, isset($datos['idcategoria']) ? $datos['idcategoria'] : null);
		if ($actual === null) { return $err('No encontré esa categoría en tu local. Usa listar_categorias.'); }
		if (!$v) { return $err('¿Qué quieres cambiar de la categoría?'); }
		$final = array_merge($actual, $v);
	}
	if ((trim($final['hora_ini']) === '') !== (trim($final['hora_fin']) === '')) {
		return $err('Dime la hora de inicio y la de fin (o ninguna, para todo el día).');
	}
	if (isset($v['descripcion']) && $asisCatDuplicada($bd, $s, $v['descripcion'], $actual === null ? 0 : (int)$actual['idcategoria'])) {
		return $err("Ya existe la categoría {$v['descripcion']}.");
	}

	$despues = $asisCatVer($final);
	$filas = array();
	if ($actual === null) {
		foreach ($asisCatEtiquetas as $k => $et) { $filas[] = array($et, $despues[$k]); }
	} else {
		$antes = $asisCatVer($actual);
		foreach ($asisCatEtiquetas as $k => $et) {
			if ($antes[$k] !== $despues[$k]) { $filas[] = array($et, $antes[$k] . ' → ' . $despues[$k]); }
		}
		if (!$filas) { return $err('Eso ya está así. No hay nada que cambiar.'); }
		array_unshift($filas, array('Categoría', $actual['descripcion']));
	}
	$norm = array('operacion' => $op);
	if ($actual !== null) { $norm['idcategoria'] = (int)$actual['idcategoria']; }
	foreach (array('descripcion', 'detalle', 'hora_inicio', 'hora_fin', 'dias', 'visible_cliente', 'accesible_mozo') as $k) {
		if (array_key_exists($k, $datos) && $datos[$k] !== null) { $norm[$k] = $datos[$k]; }
	}
	$cols = array('descripcion', 'detalle', 'hora_ini', 'hora_fin', 'dia_disponible', 'visible_cliente', 'accesible_mozo');
	return array(
		'datos' => $norm,
		'plan' => array('id' => $actual === null ? null : (int)$actual['idcategoria'], 'fila' => array_intersect_key($final, array_flip($cols))),
		'vista_previa' => array('titulo' => $op === 'agregar' ? 'Agregar categoría' : 'Cambiar categoría', 'filas' => $filas,
			'avisos' => array(), 'campos' => (object)array())
	);
};

return array(
	'nombre' => 'categorias_carta',
	'descripcion' => 'Categorías de la carta (Configuraciones > CATEGORIAS (CARTA)), por ejemplo CARTA, MENU, DESAYUNOS. '
		. 'operacion "agregar": nombre (obligatorio), detalle, horario (hora_inicio y hora_fin en 24 h, las dos o ninguna = todo el día), '
		. 'días disponibles (por defecto todos), visible para el cliente (por defecto sí) y accesible desde el app de los mozos solo '
		. 'cuando está disponible (por defecto no). operacion "cambiar": idcategoria de listar_categorias y solo lo que cambia. '
		. 'operacion "quitar": idcategoria; no se puede si tiene platos en la carta.',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'operacion' => array('type' => 'string', 'enum' => array('agregar', 'cambiar', 'quitar')),
			'idcategoria' => array('type' => 'integer', 'description' => 'cambiar y quitar: de listar_categorias'),
			'descripcion' => array('type' => 'string', 'description' => 'nombre, máximo 80 letras'),
			'detalle' => array('type' => 'string', 'description' => 'máximo 100 letras; vacío lo borra'),
			'hora_inicio' => array('type' => 'string', 'description' => 'HH:MM 24 h; vacío = todo el día'),
			'hora_fin' => array('type' => 'string', 'description' => 'HH:MM 24 h; vacío = todo el día'),
			'dias' => array('type' => 'array', 'items' => array('type' => 'string',
				'enum' => array('lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado', 'domingo')), 'description' => 'días disponibles'),
			'visible_cliente' => array('type' => 'boolean', 'description' => 'visible para el cliente (delivery, mozo virtual)'),
			'accesible_mozo' => array('type' => 'boolean', 'description' => 'el app de los mozos la ve solo cuando está disponible')
		),
		'required' => array('operacion')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'C1');
	},
	'consultas' => array(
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
		if ($datos['operacion'] === 'quitar') {
			asisQ($bd, 'UPDATE categoria SET estado = 1 WHERE idcategoria = ? AND idorg = ? AND idsede = ?', array($p['id'], $o, $sd));
			asisQ($bd, 'UPDATE regla_carta SET estado = 1 WHERE idcategoria = ? AND idorg = ? AND idsede = ? AND estado = 0', array($p['id'], $o, $sd));
			return array('texto' => 'Listo. Recarga la página (F5) para que se aplique.', 'refrescar' => 'sistema');
		}
		$f = $p['fila'];
		$vals = array($f['descripcion'], $f['detalle'], $f['hora_ini'], $f['hora_fin'], $f['dia_disponible'], $f['visible_cliente'], $f['accesible_mozo']);
		if ($p['id'] === null) { // visible_x_hora y url_carta quedan con su DEFAULT
			asisQ($bd, 'INSERT INTO categoria (idorg, idsede, descripcion, detalle, hora_ini, hora_fin, dia_disponible, visible_cliente, accesible_mozo, estado)
				VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0)', array_merge(array($o, $sd), $vals));
		} else {
			asisQ($bd, 'UPDATE categoria SET descripcion = ?, detalle = ?, hora_ini = ?, hora_fin = ?, dia_disponible = ?, visible_cliente = ?, accesible_mozo = ?
				WHERE idcategoria = ? AND idorg = ? AND idsede = ?', array_merge($vals, array($p['id'], $o, $sd)));
		}
		return array('texto' => 'Listo. Recarga la página (F5) para que se aplique.', 'refrescar' => 'sistema');
	}
);
