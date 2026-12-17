<?php
// Asistente IA - accion tipos_consumo: agrega o quita un tipo de consumo como Configuraciones > TIPOS DE CONSUMO (parte de
// arriba) (app/page/x-configuraciones/x-configuraciones.html: xGuardarTPC -> ManejoBD_IUD tb=tipo_consumo; la x -> log.php
// op 103 estado = 1). Contrato: plan del asistente, "Contrato de una accion".
// La pantalla no cambia el nombre: aqui tampoco. titulo es NOT NULL sin DEFAULT: se guarda ''. idimpresora 0.
// El POS lee los tipos de consumo de la copia del login (::app3_woDUS): refrescar 'sistema'.

$asisTcBuscar = function ($bd, array $s, $id) {
	if (!(is_int($id) || (is_string($id) && ctype_digit(trim($id)))) || (int)$id <= 0) { return null; }
	asisQ($bd, 'SELECT idtipo_consumo, descripcion FROM tipo_consumo WHERE idtipo_consumo = ? AND idorg = ? AND idsede = ? AND estado = 0',
		array((int)$id, (int)$s['idorg'], (int)$s['idsede']));
	$r = $bd->fetchAll();
	return $r ? $r[0] : null;
};

$armar = function ($bd, array $s, array $datos) use ($asisTcBuscar) {
	$err = function ($m) { return array('errores' => array($m)); };
	$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
	$op = isset($datos['operacion']) && is_string($datos['operacion']) ? $datos['operacion'] : '';
	if ($op === 'agregar') {
		$des = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', isset($datos['descripcion']) && is_string($datos['descripcion']) ? $datos['descripcion'] : '')), 'UTF-8');
		if ($des === '') { return $err('Falta el nombre del tipo de consumo (por ejemplo PARA LLEVAR).'); }
		if (asisTextoSeguro($des) === null) { return $err('Nombre del tipo de consumo: sin los signos < > " `.'); }
		if (mb_strlen($des, 'UTF-8') > 30) { return $err('El nombre es muy largo (máximo 30 letras).'); }
		asisQ($bd, 'SELECT 1 FROM tipo_consumo WHERE idorg = ? AND idsede = ? AND estado = 0 AND UPPER(TRIM(descripcion)) = ? LIMIT 1', array($o, $sd, $des));
		if ($bd->fetchAll()) { return $err("Ya existe el tipo de consumo $des."); }
		return array('datos' => array('operacion' => 'agregar', 'descripcion' => $des), 'plan' => array('descripcion' => $des),
			'vista_previa' => array('titulo' => 'Agregar tipo de consumo', 'filas' => array(array('Tipo de consumo', $des)),
				'avisos' => array('Sale para elegir al tomar pedidos. Si debe imprimir en una impresora propia, elígela en DESPACHO E IMPRESORAS.'),
				'campos' => (object)array()));
	}
	if ($op !== 'quitar') { return $err('¿Agregar o quitar un tipo de consumo?'); }

	$tc = $asisTcBuscar($bd, $s, isset($datos['idtipo_consumo']) ? $datos['idtipo_consumo'] : null);
	if ($tc === null) { return $err('No encontré ese tipo de consumo en tu local. Usa listar_tipos_consumo.'); }
	// FOR UPDATE: en ejecutar (transaccion) bloquea las filas para que dos quitar a la vez no dejen el local sin ninguno
	asisQ($bd, 'SELECT COUNT(*) FROM tipo_consumo WHERE idorg = ? AND idsede = ? AND estado = 0 FOR UPDATE', array($o, $sd));
	if ((int)$bd->fetchColumn() <= 1) { return $err('No puedes quitar el último tipo de consumo del local.'); }
	// REGLA: con costos adicionales activos no se quita (quedarian cobrandose en un tipo que ya no existe)
	asisQ($bd, 'SELECT DISTINCT a.descripcion FROM conf_print_adicionales a JOIN conf_print cp ON cp.idconf_print = a.idconf_print
		WHERE cp.idorg = ? AND cp.idsede = ? AND a.idtipo_consumo = ? AND a.estado = 0 ORDER BY a.descripcion', array($o, $sd, (int)$tc['idtipo_consumo']));
	$costos = array_map(function ($f) { return $f['descripcion']; }, $bd->fetchAll());
	if ($costos) { return $err('Ese tipo de consumo tiene costos adicionales (' . implode(', ', $costos) . '). Quítalos primero.'); }
	return array('datos' => array('operacion' => 'quitar', 'idtipo_consumo' => (int)$tc['idtipo_consumo']),
		'plan' => array('id' => (int)$tc['idtipo_consumo']),
		'vista_previa' => array('titulo' => 'Quitar tipo de consumo', 'filas' => array(array('Tipo de consumo', $tc['descripcion'] . ' → se quita')),
			'avisos' => array('Ya no se podrá elegir al tomar pedidos.'), 'campos' => (object)array()));
};

return array(
	'nombre' => 'tipos_consumo',
	'descripcion' => 'Agrega o quita tipos de consumo del local (Configuraciones > TIPOS DE CONSUMO), por ejemplo CONSUMIR EN EL LOCAL, '
		. 'PARA LLEVAR, DELIVERY. operacion "agregar": el nombre (máximo 30 letras). operacion "quitar": idtipo_consumo de '
		. 'listar_tipos_consumo; no se puede si tiene costos adicionales ni si es el último. El nombre no se puede cambiar: si lo piden, '
		. 'explica que se agrega uno nuevo y se quita el anterior.',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'operacion' => array('type' => 'string', 'enum' => array('agregar', 'quitar')),
			'descripcion' => array('type' => 'string', 'description' => 'agregar: nombre, máximo 30 letras'),
			'idtipo_consumo' => array('type' => 'integer', 'description' => 'quitar: de listar_tipos_consumo')
		),
		'required' => array('operacion')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'C1');
	},
	'consultas' => array(
		// copia exacta de costo_adicional.php (una consulta repetida entre acciones debe ser la misma)
		'listar_tipos_consumo' => array(
			'descripcion' => 'Tipos de consumo de este local (Consumir en el local, Para llevar, Delivery...).',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) {
				asisQ($bd, 'SELECT idtipo_consumo, descripcion FROM tipo_consumo WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY idtipo_consumo',
					array((int)$s['idorg'], (int)$s['idsede']));
				return array_map(function ($f) { return array('idtipo_consumo' => (int)$f['idtipo_consumo'], 'descripcion' => $f['descripcion']); }, $bd->fetchAll());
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
			asisQ($bd, "INSERT INTO tipo_consumo (idorg, idsede, descripcion, titulo, idimpresora, estado) VALUES (?, ?, ?, '', 0, 0)",
				array($o, $sd, $p['descripcion']));
		} else {
			asisQ($bd, 'UPDATE tipo_consumo SET estado = 1 WHERE idtipo_consumo = ? AND idorg = ? AND idsede = ?', array($p['id'], $o, $sd));
		}
		return array('texto' => 'Listo. Recarga la página (F5) para que se aplique.', 'refrescar' => 'sistema');
	}
);
