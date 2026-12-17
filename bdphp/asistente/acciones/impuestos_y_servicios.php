<?php
// Asistente IA - accion impuestos_y_servicios: Configuraciones > DATOS DE IMPRESION, parte de abajo (conf_print_detalle).
// Impuestos (es_impuesto = 1): casilla -> log.php op 106 campo activo; porcentaje -> op 2107. No se agregan ni borran.
// Servicios no facturables (es_impuesto = 0): xAddPorcentaje -> ManejoBD_IUD tb=conf_print_detalle; la x -> estado = 1.
// OJO activo INVERTIDO: 0 = se cobra (casilla marcada), 1 = exonerado. porcentaje es varchar(4).
// Siempre por el idconf_print de la sede: la copia del login (log.php op 3010) busca por conf_print.idsede.
// Contrato: plan del asistente, "Contrato de una accion".

$isErr = function ($m) { return array('errores' => array($m)); };

$isConf = function ($bd, array $s) {
	asisQ($bd, 'SELECT idconf_print FROM conf_print WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY idconf_print LIMIT 1',
		array((int)$s['idorg'], (int)$s['idsede']));
	$r = $bd->fetchAll();
	return $r ? (int)$r[0]['idconf_print'] : null;
};

$isFilas = function ($bd, int $conf): array {
	asisQ($bd, 'SELECT idconf_print_detalle, descripcion, porcentaje, es_impuesto, activo, is_opcional FROM conf_print_detalle
		WHERE idconf_print = ? AND estado = 0 ORDER BY es_impuesto DESC, idconf_print_detalle', array($conf));
	$r = array();
	foreach ($bd->fetchAll() as $f) {
		$r[(int)$f['idconf_print_detalle']] = array('id' => (int)$f['idconf_print_detalle'], 'tipo' => (int)$f['es_impuesto'] === 1 ? 'impuesto' : 'servicio',
			'descripcion' => $f['descripcion'], 'porcentaje' => $f['porcentaje'], 'se_cobra' => (int)$f['activo'] === 0, 'opcional' => (string)$f['is_opcional'] === '1');
	}
	return $r;
};

// numero de 0 a 100 que quepa en varchar(4): "18", "10.5", "100"; null si no
$isPorcentaje = function ($v): ?string {
	$n = asisNum($v);
	if ($n === null || $n > 100) { return null; }
	$t = rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
	return strlen($t) <= 4 ? $t : null;
};
$isCobra = function (bool $c) { return $c ? 'Se cobra' : 'No se cobra (exonerado)'; };

$armar = function ($bd, array $s, array $datos) use ($isErr, $isConf, $isFilas, $isPorcentaje, $isCobra) {
	$op = isset($datos['operacion']) && is_string($datos['operacion']) ? $datos['operacion'] : '';
	$ops = array('impuesto_activo', 'impuesto_porcentaje', 'agregar_servicio', 'quitar_servicio');
	if (!in_array($op, $ops, true)) { return $isErr('¿Qué quieres hacer: cobrar o exonerar un impuesto, cambiar su porcentaje, agregar o quitar un servicio?'); }
	$conf = $isConf($bd, $s);
	if ($conf === null) { return $isErr('Primero guarda los datos de impresión del local (Configuraciones > DATOS DE IMPRESION > Guardar Cambios).'); }
	$filas = $isFilas($bd, $conf);
	$vp = function ($titulo, array $f, array $avisos = array()) {
		return array('titulo' => $titulo, 'filas' => $f, 'avisos' => array_merge($avisos,
			array('Se aplica al recargar la página (F5). En las otras computadoras, cuando vuelvan a iniciar sesión.')), 'campos' => (object)array());
	};

	if ($op === 'agregar_servicio') {
		$des = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', isset($datos['descripcion']) && is_string($datos['descripcion']) ? $datos['descripcion'] : '')), 'UTF-8');
		if ($des === '') { return $isErr('Falta el nombre del servicio (por ejemplo SERVICIO).'); }
		if (asisTextoSeguro($des) === null) { return $isErr('Nombre del servicio: sin los signos < > " `.'); }
		if (mb_strlen($des, 'UTF-8') > 80) { return $isErr('El nombre es muy largo (máximo 80 letras).'); }
		foreach ($filas as $f) {
			if (mb_strtoupper(trim($f['descripcion']), 'UTF-8') === $des) { return $isErr("Ya existe $des en tu local."); }
		}
		$por = $isPorcentaje(isset($datos['porcentaje']) ? $datos['porcentaje'] : null);
		if ($por === null || (float)$por <= 0) { return $isErr('El porcentaje debe ser mayor a 0 y como máximo 100 (por ejemplo 10 o 2.5).'); }
		if (!isset($datos['opcional']) || !is_bool($datos['opcional'])) { return $isErr('¿Se cobra siempre o solo cuando lo marcan (opcional)?'); }
		$opc = $datos['opcional'];
		return array(
			'datos' => array('operacion' => $op, 'descripcion' => $des, 'porcentaje' => $por, 'opcional' => $opc),
			'plan' => array('conf' => $conf, 'descripcion' => $des, 'porcentaje' => $por, 'opcional' => $opc ? '1' : '0'),
			'vista_previa' => $vp('Agregar servicio no facturable', array(array('Servicio', $des), array('Porcentaje', "$por%"),
				array('Se cobra', $opc ? 'Solo si lo marcan (opcional)' : 'Siempre (automático)')),
				array($opc ? 'Se suma a la cuenta solo cuando lo marcan.' : "Se suma $por% a la cuenta de todos los pedidos."))
		);
	}

	$id = isset($datos['id']) && (is_int($datos['id']) || (is_string($datos['id']) && ctype_digit($datos['id']))) ? (int)$datos['id'] : 0;
	$esServ = $op === 'quitar_servicio';
	if (!isset($filas[$id]) || $filas[$id]['tipo'] !== ($esServ ? 'servicio' : 'impuesto')) {
		if (isset($filas[$id]) && !$esServ) { return $isErr('Eso es un servicio, no un impuesto. Para cambiarlo, quítalo y agrégalo de nuevo.'); }
		if (isset($filas[$id])) { return $isErr('Los impuestos no se quitan. Puedes dejar de cobrarlo (exonerado).'); }
		return $isErr(($esServ ? 'No encontré ese servicio' : 'No encontré ese impuesto') . ' en tu local. Usa listar_impuestos_y_servicios.');
	}
	$f = $filas[$id];

	if ($esServ) {
		return array(
			'datos' => array('operacion' => $op, 'id' => $id),
			'plan' => array('conf' => $conf, 'id' => $id, 'cambios' => array('estado' => 1), 'descripcion' => $f['descripcion']),
			'vista_previa' => $vp('Quitar servicio', array(array($f['descripcion'], "{$f['porcentaje']}% → se quita")), array('Deja de sumarse a la cuenta.'))
		);
	}
	if ($op === 'impuesto_activo') {
		if (!isset($datos['activo']) || !is_bool($datos['activo'])) { return $isErr('¿Se cobra o no se cobra (exonerado)?'); }
		$c = $datos['activo'];
		if ($c === $f['se_cobra']) { return $isErr('Eso ya está así. No hay nada que cambiar.'); }
		return array(
			'datos' => array('operacion' => $op, 'id' => $id, 'activo' => $c),
			'plan' => array('conf' => $conf, 'id' => $id, 'cambios' => array('activo' => $c ? 0 : 1), 'descripcion' => $f['descripcion']),
			'vista_previa' => $vp('Impuesto ' . $f['descripcion'], array(array($f['descripcion'], $isCobra($f['se_cobra']) . ' → ' . $isCobra($c))))
		);
	}
	$por = $isPorcentaje(isset($datos['porcentaje']) ? $datos['porcentaje'] : null);
	if ($por === null) { return $isErr('El porcentaje debe ser un número de 0 a 100 (por ejemplo 18 o 10.5).'); }
	if (is_numeric($f['porcentaje']) && (float)$f['porcentaje'] === (float)$por) { return $isErr('Eso ya está así. No hay nada que cambiar.'); }
	return array(
		'datos' => array('operacion' => $op, 'id' => $id, 'porcentaje' => $por),
		'plan' => array('conf' => $conf, 'id' => $id, 'cambios' => array('porcentaje' => $por), 'descripcion' => $f['descripcion']),
		'vista_previa' => $vp('Impuesto ' . $f['descripcion'], array(array('Porcentaje de ' . $f['descripcion'], "{$f['porcentaje']}% → $por%")))
	);
};

return array(
	'nombre' => 'impuestos_y_servicios',
	'descripcion' => 'Impuestos y servicios no facturables del local (Configuraciones > DATOS DE IMPRESION, parte de abajo). '
		. 'Impuestos (como el I.G.V): no se agregan ni se quitan; operacion "impuesto_activo" con id y activo (true = se cobra, '
		. 'false = exonerado) u operacion "impuesto_porcentaje" con id y porcentaje (0 a 100). '
		. 'Servicios no facturables (propina, servicio de atención): operacion "agregar_servicio" con descripcion, porcentaje '
		. '(mayor a 0) y opcional (true = se cobra solo si lo marcan; false = siempre); operacion "quitar_servicio" con id. '
		. 'Un servicio no se edita: se quita y se agrega. Usa listar_impuestos_y_servicios para los ids.',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'operacion' => array('type' => 'string', 'enum' => array('impuesto_activo', 'impuesto_porcentaje', 'agregar_servicio', 'quitar_servicio')),
			'id' => array('type' => 'integer', 'description' => 'De listar_impuestos_y_servicios'),
			'activo' => array('type' => 'boolean', 'description' => 'impuesto_activo: true = se cobra, false = exonerado'),
			'porcentaje' => array('type' => array('string', 'number'), 'description' => 'impuesto_porcentaje y agregar_servicio: de 0 a 100'),
			'descripcion' => array('type' => 'string', 'description' => 'agregar_servicio: nombre (máximo 80)'),
			'opcional' => array('type' => 'boolean', 'description' => 'agregar_servicio: true = solo si lo marcan')
		),
		'required' => array('operacion')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'C1');
	},
	'consultas' => array(
		'listar_impuestos_y_servicios' => array(
			'descripcion' => 'Impuestos y servicios no facturables de este local, con su porcentaje y si se cobran.',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) use ($isConf, $isFilas) {
				$conf = $isConf($bd, $s);
				if ($conf === null) { return array(); }
				return array_values(array_map(function ($f) {
					return array('id' => $f['id'], 'tipo' => $f['tipo'], 'descripcion' => $f['descripcion'], 'porcentaje' => $f['porcentaje'],
						'cobro' => $f['tipo'] === 'impuesto' ? ($f['se_cobra'] ? 'se cobra' : 'exonerado') : ($f['opcional'] ? 'opcional' : 'automático'));
				}, $isFilas($bd, $conf)));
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
		$fin = ' Recarga la página (F5) para que se aplique.';
		if ($datos['operacion'] === 'agregar_servicio') {
			// mismas columnas que ManejoBD_IUD tb=conf_print_detalle; es_impuesto 0, activo 0 (se cobra), estado 0
			asisQ($bd, 'INSERT INTO conf_print_detalle (idconf_print, descripcion, porcentaje, es_impuesto, activo, estado, idorg, idsede, is_opcional)
				VALUES (?, ?, ?, 0, 0, 0, ?, ?, ?)', array($p['conf'], $p['descripcion'], $p['porcentaje'], (int)$s['idorg'], (int)$s['idsede'], $p['opcional']));
			return array('texto' => "Listo. Se agregó {$p['descripcion']}." . $fin, 'refrescar' => 'sistema');
		}
		// columna de la lista fija (estado, activo o porcentaje), nunca de la IA; el id ya se valido contra el conf_print de la sede
		$col = array_keys($p['cambios'])[0];
		asisQ($bd, "UPDATE conf_print_detalle SET $col = ? WHERE idconf_print_detalle = ? AND idconf_print = ? AND estado = 0 AND idorg = ? AND idsede = ?",
			array($p['cambios'][$col], $p['id'], $p['conf'], (int)$s['idorg'], (int)$s['idsede']));
		$hecho = $datos['operacion'] === 'quitar_servicio' ? 'Se quitó' : 'Se cambió';
		return array('texto' => "Listo. $hecho {$p['descripcion']}." . $fin, 'refrescar' => 'sistema');
	}
);
