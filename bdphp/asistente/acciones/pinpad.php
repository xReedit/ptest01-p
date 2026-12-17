<?php
// Asistente IA - accion pinpad: agrega o quita pin pads del local, como Configuraciones > PIN PAD
// (x-comp-handler-pinpad.html -> log_010.php add-pinpad / remove-pinpad). Contrato: plan del asistente, "Contrato de una accion".
// Asignar el pin pad a una caja se hace en cada computadora (fuera de alcance).

// texto en mayusculas, sin espacios al borde ni dobles (conMayusculas de la pantalla)
$ppTexto = function ($v) {
	return is_string($v) ? mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $v)), 'UTF-8') : '';
};

$ppActivos = function ($bd, array $s) {
	asisQ($bd, 'SELECT idsede_pinpad AS id, descripcion, pinpad_sn, area FROM sede_pinpad WHERE idsede = ? AND estado = 0 ORDER BY idsede_pinpad',
		array((int)$s['idsede']));
	return array_map(function ($f) {
		return array('id' => (int)$f['id'], 'modelo' => (string)$f['descripcion'], 'serie' => trim($f['pinpad_sn']), 'area' => trim($f['area']));
	}, $bd->fetchAll());
};

$armar = function ($bd, array $s, array $datos) use ($ppTexto, $ppActivos) {
	$err = function ($m) { return array('errores' => array($m)); };
	$op = isset($datos['operacion']) && is_string($datos['operacion']) ? $datos['operacion'] : '';
	if ($op === 'agregar') {
		$modelo = $ppTexto(isset($datos['modelo']) ? $datos['modelo'] : '');
		$serie = str_replace(' ', '', $ppTexto(isset($datos['serie']) ? $datos['serie'] : ''));
		$area = $ppTexto(isset($datos['area']) ? $datos['area'] : '');
		foreach (array('Modelo' => $modelo, 'Área' => $area) as $et => $t) {
			if (asisTextoSeguro($t) === null) { return $err("$et: sin los signos < > \" `."); }
		}
		if ($modelo === '') { return $err('Falta el modelo del pin pad (por ejemplo P400).'); }
		if (mb_strlen($modelo, 'UTF-8') > 50) { return $err('El modelo es muy largo (máximo 50 letras).'); }
		if ($serie === '') { return $err('Falta el número de serie (SN), está atrás del pin pad.'); }
		if (strlen($serie) > 30 || !preg_match('/^[A-Z0-9._\/-]+$/', $serie)) { return $err('El número de serie son letras, números o guiones (máximo 30).'); }
		if ($area === '') { return $err('¿Dónde estará el pin pad? Por ejemplo CAJA 1.'); }
		if (mb_strlen($area, 'UTF-8') > 30) { return $err('El área es muy larga (máximo 30 letras).'); }
		foreach ($ppActivos($bd, $s) as $e) {
			if (strtoupper($e['serie']) === $serie) { return $err("Ese pin pad ya está agregado (en {$e['area']})."); }
		}
		return array(
			'datos' => array('operacion' => 'agregar', 'modelo' => $modelo, 'serie' => $serie, 'area' => $area),
			'plan' => array('modelo' => $modelo, 'serie' => $serie, 'area' => $area),
			'vista_previa' => array('titulo' => 'Agregar pin pad',
				'filas' => array(array('Modelo', $modelo), array('Número de serie', $serie), array('Área', $area)),
				'avisos' => array('Luego, en la computadora de esa caja, asígnale este pin pad y haz la prueba.'), 'campos' => (object)array())
		);
	}
	if ($op === 'quitar') {
		$id = isset($datos['id']) && (is_int($datos['id']) || (is_string($datos['id']) && ctype_digit($datos['id']))) ? (int)$datos['id'] : 0;
		$sel = null;
		foreach ($ppActivos($bd, $s) as $e) { if ($e['id'] === $id) { $sel = $e; } }
		if ($sel === null) { return $err('No encontré ese pin pad en tu local. Usa listar_pinpads.'); }
		return array(
			'datos' => array('operacion' => 'quitar', 'id' => $id),
			'plan' => array('id' => $id),
			'vista_previa' => array('titulo' => 'Quitar pin pad',
				'filas' => array(array("{$sel['modelo']} {$sel['serie']} ({$sel['area']})", 'se quita')),
				'avisos' => array('Las cajas que tenían asignado este pin pad dejan de usarlo.'), 'campos' => (object)array())
		);
	}
	return $err('¿Agregar o quitar un pin pad?');
};

return array(
	'nombre' => 'pinpad',
	'descripcion' => 'Pin pads (lectores de tarjeta) del local, Configuraciones > PIN PAD. '
		. 'operacion "agregar": modelo (por ejemplo P400), serie (el número SN que está atrás del equipo) y area donde estará (por ejemplo CAJA 1); los tres son obligatorios. '
		. 'operacion "quitar": manda el id de listar_pinpads. '
		. 'Asignar el pin pad a una caja se hace en cada computadora, no aquí.',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'operacion' => array('type' => 'string', 'enum' => array('agregar', 'quitar')),
			'modelo' => array('type' => 'string', 'description' => 'agregar: por ejemplo P400'),
			'serie' => array('type' => 'string', 'description' => 'agregar: número de serie (SN) del equipo'),
			'area' => array('type' => 'string', 'description' => 'agregar: dónde estará, por ejemplo CAJA 1'),
			'id' => array('type' => 'integer', 'description' => 'quitar: de listar_pinpads')
		),
		'required' => array('operacion')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'C1');
	},
	'consultas' => array(
		'listar_pinpads' => array(
			'descripcion' => 'Pin pads activos de este local (modelo, número de serie y área).',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) use ($ppActivos) { return $ppActivos($bd, $s); }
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
		if ($datos['operacion'] === 'agregar') {
			asisQ($bd, 'INSERT INTO sede_pinpad (idsede, descripcion, pinpad_sn, area, fecha_registro, idusuario) VALUES (?, ?, ?, ?, NOW(), ?)',
				array((int)$s['idsede'], $p['modelo'], $p['serie'], $p['area'], (int)$s['idusuario']));
			return array('texto' => 'Listo. Pin pad agregado. Recarga la página (F5) para que se aplique.', 'refrescar' => 'sistema');
		}
		asisQ($bd, 'UPDATE sede_pinpad SET estado = 1 WHERE idsede_pinpad = ? AND idsede = ? AND estado = 0', array($p['id'], (int)$s['idsede']));
		return array('texto' => 'Listo. Pin pad quitado. Recarga la página (F5) para que se aplique.', 'refrescar' => 'sistema');
	}
);
