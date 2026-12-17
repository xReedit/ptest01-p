<?php
// Asistente IA - accion series_comprobantes: agrega o quita series de comprobante del local, como Configuraciones >
// EMISION DE COMPROBANTES (app/page/x-configuraciones/config_comporbantes.js -> ManejoBD_IUD tb=tipo_comprobante_serie;
// la x -> estado = 1). Contrato: plan del asistente, "Contrato de una accion".
// Solo la sede de la sesion (la pantalla deja elegir cualquier sede de la org; aqui no).
// OJO serie: en la BD se guardan los 3 caracteres SIN la letra ("001"); xJsonSunat.js arma el numero SUNAT con la
// primera letra de tipo_comprobante.descripcion (BOLETA -> "B" + "001"). Por eso B001/F001 se guarda como "001".
// correlativo = ultimo numero ya emitido: procedure_get_num_comprobante usa correlativo + 1.
// No toca facturacion_correlativo_api ni is_deshabilitado_cpe (soporte); de sede solo LEE ruc_cpe.

// tipo para la IA => idtipo_comprobante (tabla tipo_comprobante), letra SUNAT, nombre en plural
$serTipos = array(
	'ticket'  => array('id' => 1, 'letra' => '',  'plural' => 'tickets'),
	'boleta'  => array('id' => 2, 'letra' => 'B', 'plural' => 'boletas'),
	'factura' => array('id' => 3, 'letra' => 'F', 'plural' => 'facturas')
);

// series activas del local (solo ticket, boleta y factura)
$serActivas = function ($bd, array $s) use ($serTipos) {
	asisQ($bd, 'SELECT idtipo_comprobante_serie AS id, idtipo_comprobante AS idtipo, serie, correlativo FROM tipo_comprobante_serie
		WHERE idorg = ? AND idsede = ? AND estado = 0 AND idtipo_comprobante IN (1, 2, 3) ORDER BY idtipo_comprobante, serie',
		array((int)$s['idorg'], (int)$s['idsede']));
	$r = array();
	foreach ($bd->fetchAll() as $f) {
		foreach ($serTipos as $k => $t) {
			if ($t['id'] === (int)$f['idtipo']) {
				$r[] = array('id' => (int)$f['id'], 'tipo' => $k, 'serie' => $t['letra'] . trim($f['serie']), 'guardada' => trim($f['serie']),
					'ultimo' => (int)$f['correlativo']);
			}
		}
	}
	return $r;
};

$armarAgregar = function ($bd, array $s, array $datos) use ($serTipos, $serActivas) {
	$err = function ($m) { return array('errores' => array($m)); };
	$tipo = isset($datos['tipo']) && is_string($datos['tipo']) ? strtolower(trim($datos['tipo'])) : '';
	if (!isset($serTipos[$tipo])) { return $err('¿Para ticket, boleta o factura?'); }
	$t = $serTipos[$tipo];

	$serie = isset($datos['serie']) && (is_string($datos['serie']) || is_int($datos['serie'])) ? strtoupper(trim((string)$datos['serie'])) : '';
	if ($t['letra'] === '') {
		if (!preg_match('/^[A-Z0-9]{1,5}$/', $serie)) { return $err('La serie del ticket son de 1 a 5 letras o números, por ejemplo 001.'); }
		$guardada = $serie;
	} else {
		if (!preg_match('/^' . $t['letra'] . '[A-Z0-9]{3}$/', $serie)) {
			return $err("La serie de {$t['plural']} son 4 letras o números y empieza con {$t['letra']}, por ejemplo {$t['letra']}001.");
		}
		$guardada = substr($serie, 1);
	}

	$c = isset($datos['correlativo']) ? $datos['correlativo'] : null;
	$n = is_int($c) ? $c : (is_string($c) && preg_match('/^\s*\d{1,8}\s*$/', $c) ? (int)trim($c) : null);
	if ($n === null || $n < 0 || $n > 99999999) { return $err('El último número emitido debe ser un número entero de 0 a 99999999 (0 si aún no emites).'); }

	$avisos = array();
	foreach ($serActivas($bd, $s) as $e) {
		if ($e['tipo'] !== $tipo) { continue; }
		if ($e['guardada'] === $guardada) { return $err('Esa serie ya existe.'); }
		$avisos[] = "Ya tienes la serie {$e['serie']} para {$t['plural']}; quedarán dos.";
	}
	// otro local activo de la empresa con el mismo RUC (no vacio) y la misma serie activa: SUNAT veria numeros repetidos
	asisQ($bd, 'SELECT TRIM(ruc_cpe) FROM sede WHERE idsede = ? AND idorg = ?', array((int)$s['idsede'], (int)$s['idorg']));
	$ruc = (string)$bd->fetchColumn();
	if ($ruc !== '') {
		asisQ($bd, 'SELECT 1 FROM sede o JOIN tipo_comprobante_serie t ON t.idsede = o.idsede
			WHERE o.idorg = ? AND o.idsede <> ? AND o.estado = 0 AND TRIM(o.ruc_cpe) = ?
				AND t.estado = 0 AND t.idtipo_comprobante = ? AND TRIM(t.serie) = ? LIMIT 1',
			array((int)$s['idorg'], (int)$s['idsede'], $ruc, $t['id'], $guardada));
		if ($bd->fetchAll()) { return $err('Otro local con tu mismo RUC ya usa esa serie. Elige otra.'); }
	}
	$avisos[] = 'Si pones un número menor al último emitido, se repetirán números.';
	return array(
		'datos' => array('operacion' => 'agregar', 'tipo' => $tipo, 'serie' => $serie, 'correlativo' => $n),
		'plan' => array('idtipo' => $t['id'], 'serie' => $guardada, 'correlativo' => $n),
		'vista_previa' => array('titulo' => 'Agregar serie de comprobante', 'filas' => array(
				array('Comprobante', ucfirst($tipo)), array('Serie', $serie), array('Último número emitido', (string)$n),
				array('Próximo', "El próximo comprobante será $serie-" . ($n + 1))),
			'avisos' => $avisos, 'campos' => (object)array())
	);
};

$armarQuitar = function ($bd, array $s, array $datos) use ($serTipos, $serActivas) {
	$err = function ($m) { return array('errores' => array($m)); };
	$id = isset($datos['id']) && (is_int($datos['id']) || (is_string($datos['id']) && ctype_digit($datos['id']))) ? (int)$datos['id'] : 0;
	$activas = $serActivas($bd, $s);
	$sel = null;
	foreach ($activas as $e) { if ($e['id'] === $id) { $sel = $e; } }
	if ($sel === null) { return $err('No encontré esa serie en tu local. Usa listar_series_comprobantes.'); }
	// REGLA: la unica serie activa de su tipo no se quita (cualquier tipo, con o sin facturacion electronica).
	// FOR UPDATE: en ejecutar (transaccion) bloquea las filas para que dos quitar a la vez no dejen el tipo sin serie
	asisQ($bd, 'SELECT COUNT(*) FROM tipo_comprobante_serie WHERE idorg = ? AND idsede = ? AND estado = 0 AND idtipo_comprobante = ? FOR UPDATE',
		array((int)$s['idorg'], (int)$s['idsede'], $serTipos[$sel['tipo']]['id']));
	if ((int)$bd->fetchColumn() <= 1) { return $err("Es tu única serie de {$sel['tipo']}. Primero agrega la nueva."); }
	return array(
		'datos' => array('operacion' => 'quitar', 'id' => $id),
		'plan' => array('id' => $id),
		'vista_previa' => array('titulo' => 'Quitar serie de comprobante', 'filas' => array(
				array(ucfirst($sel['tipo']) . ' ' . $sel['serie'], "último número {$sel['ultimo']} → se quita")),
			'avisos' => array('Los comprobantes ya emitidos con esta serie no cambian.'), 'campos' => (object)array())
	);
};

$armar = function ($bd, array $s, array $datos) use ($armarAgregar, $armarQuitar) {
	$op = isset($datos['operacion']) && is_string($datos['operacion']) ? $datos['operacion'] : '';
	if ($op === 'agregar') { return $armarAgregar($bd, $s, $datos); }
	if ($op === 'quitar') { return $armarQuitar($bd, $s, $datos); }
	return array('errores' => array('¿Agregar o quitar una serie?'));
};

return array(
	'nombre' => 'series_comprobantes',
	'descripcion' => 'Series de comprobante de este local (Configuraciones > EMISION DE COMPROBANTES). '
		. 'operacion "agregar": tipo (ticket, boleta o factura), serie (boleta: 4 caracteres que empiezan con B, como B001; '
		. 'factura: empieza con F, como F001; ticket: de 1 a 5 letras o números) y correlativo = el ÚLTIMO número ya emitido '
		. '(0 si aún no emite; el siguiente sale con +1). '
		. 'operacion "quitar": manda el id de listar_series_comprobantes. No hay editar: para cambiar el número se quita y se agrega. '
		. 'Prender o apagar la facturación electrónica y los tokens se hacen con soporte, no aquí.',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'operacion' => array('type' => 'string', 'enum' => array('agregar', 'quitar')),
			'tipo' => array('type' => 'string', 'enum' => array('ticket', 'boleta', 'factura'), 'description' => 'agregar'),
			'serie' => array('type' => 'string', 'description' => 'agregar: por ejemplo B001, F001 o 001 para ticket'),
			'correlativo' => array('type' => 'integer', 'description' => 'agregar: último número ya emitido (0 si aún no emite)'),
			'id' => array('type' => 'integer', 'description' => 'quitar: de listar_series_comprobantes')
		),
		'required' => array('operacion')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'C1');
	},
	'consultas' => array(
		'listar_series_comprobantes' => array(
			'descripcion' => 'Series de comprobante activas de este local, con el último número emitido y el próximo.',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) use ($serActivas) {
				return array_map(function ($e) {
					return array('id' => $e['id'], 'tipo' => $e['tipo'], 'serie' => $e['serie'], 'ultimo_numero' => $e['ultimo'], 'proximo_numero' => $e['ultimo'] + 1);
				}, $serActivas($bd, $s));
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
		if ($datos['operacion'] === 'agregar') {
			asisQ($bd, 'INSERT INTO tipo_comprobante_serie (idtipo_comprobante, idorg, idsede, serie, correlativo) VALUES (?, ?, ?, ?, ?)',
				array($p['idtipo'], (int)$s['idorg'], (int)$s['idsede'], $p['serie'], $p['correlativo']));
			return array('texto' => 'Listo. Serie agregada. Recarga la página (F5) para que se aplique.', 'refrescar' => 'sistema');
		}
		asisQ($bd, 'UPDATE tipo_comprobante_serie SET estado = 1 WHERE idtipo_comprobante_serie = ? AND idorg = ? AND idsede = ? AND estado = 0',
			array($p['id'], (int)$s['idorg'], (int)$s['idsede']));
		return array('texto' => 'Listo. Serie quitada. Recarga la página (F5) para que se aplique.', 'refrescar' => 'sistema');
	}
);
