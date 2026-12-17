<?php
// Asistente IA - accion asignar_impresora: a qué zona de despacho imprime cada cosa, como Configuraciones >
// DESPACHO E IMPRESORAS (x-configuraciones.html): "Secciones e impresoras" (log.php op 4010 / 40100), "Impresora por
// canal de consumo" (op 40103), "Secciones de Bodega" (op 40101, lista de op 40901) y "Otros comprobantes" (op 4011/4012).
// Contrato: plan del asistente, "Contrato de una accion". idimpresora 0 = Ninguna.
// tipo_consumo.idimpresora es tinyint(4): mas de 127 se guardaria como 127 (otra impresora) -> se rechaza.

require_once __DIR__ . '/../_impresoras.php';

$aiErr = function ($m) { return array('errores' => array($m)); };

// destino => etiqueta de la fila y consulta de lo que se puede asignar (id, nombre, impresora actual). Texto fijo.
$aiDestinos = array(
	'seccion'         => 'Sección',
	'seccion_segunda' => 'Sección',
	'tipo_consumo'    => 'Tipo de consumo',
	'documento'       => '',
	'familia_bodega'  => 'Familia'
);

// familias de la sede con productos en un almacen bodega que imprime comanda (como op 40901; arranca por almacen: indice idorg)
$aiFamilias = function ($bd, array $s): array {
	asisQ($bd, 'SELECT DISTINCT pf.idproducto_familia, pf.descripcion, pf.idimpresora
		FROM almacen a
			JOIN producto_stock ps ON ps.idalmacen = a.idalmacen
			JOIN producto p ON p.idproducto = ps.idproducto
			JOIN producto_familia pf ON pf.idproducto_familia = p.idproducto_familia
		WHERE a.idorg = ? AND a.bodega = 1 AND a.imprimir_comanda = 1 AND pf.idorg = ? AND pf.idsede = ?
		ORDER BY pf.descripcion', array((int)$s['idorg'], (int)$s['idorg'], (int)$s['idsede']));
	$r = array();
	foreach ($bd->fetchAll() as $f) { $r[(string)$f['idproducto_familia']] = array('nombre' => $f['descripcion'], 'imp' => (int)$f['idimpresora']); }
	return $r;
};

// documentos (tipo_otro) y su impresora actual; con filas duplicadas del legacy manda la ultima (como la pantalla)
$aiDocumentos = function ($bd, array $s): array {
	asisQ($bd, 'SELECT idtipo_otro, descripcion FROM tipo_otro WHERE estado = 0 ORDER BY idtipo_otro DESC', array());
	$r = array();
	foreach ($bd->fetchAll() as $f) { $r[(int)$f['idtipo_otro']] = array('nombre' => $f['descripcion'], 'imp' => 0, 'existe' => false); }
	asisQ($bd, 'SELECT idtipo_otro, idimpresora FROM conf_print_otros WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY conf_print_otros',
		array((int)$s['idorg'], (int)$s['idsede']));
	foreach ($bd->fetchAll() as $f) {
		$t = (int)$f['idtipo_otro'];
		if (isset($r[$t])) { $r[$t]['imp'] = (int)$f['idimpresora']; $r[$t]['existe'] = true; }
	}
	return $r;
};

// lo asignable de un destino: id => {nombre, imp}
$aiOpciones = function ($bd, array $s, string $destino) use ($aiFamilias, $aiDocumentos): array {
	if ($destino === 'familia_bodega') { return $aiFamilias($bd, $s); }
	if ($destino === 'documento') { return $aiDocumentos($bd, $s); }
	$p = array((int)$s['idorg'], (int)$s['idsede']);
	if ($destino === 'tipo_consumo') {
		asisQ($bd, 'SELECT idtipo_consumo AS id, descripcion, idimpresora AS imp FROM tipo_consumo WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY idtipo_consumo', $p);
	} else {
		$col = $destino === 'seccion_segunda' ? 'idimpresora_otro' : 'idimpresora'; // lista fija
		asisQ($bd, "SELECT idseccion AS id, descripcion, $col AS imp FROM seccion WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY sec_orden, idseccion", $p);
	}
	$r = array();
	foreach ($bd->fetchAll() as $f) { $r[(int)$f['id']] = array('nombre' => $f['descripcion'], 'imp' => (int)$f['imp']); }
	return $r;
};

// id / ids de la IA -> lista sin repetidos (enteros; familias: texto; documentos: -1 a -7)
$aiIds = function (array $datos, string $destino): array {
	$v = isset($datos['ids']) && is_array($datos['ids']) ? $datos['ids'] : (isset($datos['id']) ? array($datos['id']) : array());
	$r = array();
	foreach ($v as $x) {
		if ($destino === 'familia_bodega') {
			if ((is_string($x) || is_int($x)) && preg_match('/^[A-Za-z0-9]{1,10}$/', trim((string)$x))) { $r[trim((string)$x)] = true; }
			else { return array(); }
		} elseif ($destino === 'documento') {
			if ((is_int($x) && abs($x) < 1e9) || (is_string($x) && preg_match('/^\s*-?\d{1,9}\s*$/', $x))) { $r[-abs((int)$x)] = true; } else { return array(); }
		} else {
			$n = asisImpEntero($x);
			if ($n === null) { return array(); }
			$r[$n] = true;
		}
	}
	return array_keys($r);
};

$armar = function ($bd, array $s, array $datos) use ($aiErr, $aiDestinos, $aiOpciones, $aiIds) {
	$destino = isset($datos['destino']) && is_string($datos['destino']) ? $datos['destino'] : '';
	if (!isset($aiDestinos[$destino])) { return $aiErr('¿Qué quieres asignar: una sección, la segunda impresora de una sección, un tipo de consumo, un comprobante o una familia de bodega?'); }
	$usa = array('seccion' => 'listar_secciones', 'seccion_segunda' => 'listar_secciones', 'tipo_consumo' => 'listar_tipos_consumo',
		'documento' => 'ver_impresion_por_destino', 'familia_bodega' => 'ver_impresion_por_destino');
	if (isset($datos['ids']) && is_array($datos['ids']) && count($datos['ids']) > 50) { return $aiErr('Son demasiados a la vez (máximo 50). Hazlo por partes.'); }
	$ids = $aiIds($datos, $destino);
	if (!$ids) { return $aiErr("¿Cuál? Usa {$usa[$destino]}."); }

	$idimp = asisImpEntero(isset($datos['idimpresora']) ? $datos['idimpresora'] : null, true);
	if ($idimp === null) { return $aiErr('¿En qué impresora? Usa listar_impresoras (0 = Ninguna).'); }
	$zonas = asisImpZonas($bd, $s);
	if ($idimp !== 0 && !isset($zonas[$idimp])) { return $aiErr('No encontré esa impresora en tu local. Usa listar_impresoras.'); }
	if ($destino === 'tipo_consumo' && $idimp > 127) { return $aiErr('Esa impresora no se puede asignar a un tipo de consumo. Llama a soporte.'); }

	$opciones = $aiOpciones($bd, $s, $destino);
	$nombres = asisImpNombres($bd, $s);
	$nuevo = asisImpNombre($nombres, $idimp);
	$filas = array(); $avisos = array(); $cambiar = array(); $crear = array();
	foreach ($ids as $id) {
		if (!isset($opciones[$id])) {
			$que = array('seccion' => 'esa sección', 'seccion_segunda' => 'esa sección', 'tipo_consumo' => 'ese tipo de consumo',
				'documento' => 'ese comprobante', 'familia_bodega' => 'esa familia de bodega');
			return $aiErr("No encontré {$que[$destino]} en tu local. Usa {$usa[$destino]}.");
		}
		$o = $opciones[$id];
		$etq = trim($aiDestinos[$destino] . ' ' . $o['nombre']) . ($destino === 'seccion_segunda' ? ' (segunda impresora)' : '');
		if ($o['imp'] === $idimp) { $avisos[] = "$etq ya imprime en $nuevo."; continue; }
		$filas[] = array($etq, asisImpNombre($nombres, $o['imp']) . " → $nuevo");
		if ($destino === 'documento' && !$o['existe']) { $crear[] = $id; } else { $cambiar[] = $id; }
	}
	if (!$filas) { return $aiErr('Eso ya está así. No hay nada que cambiar.'); }

	if ($destino === 'tipo_consumo') {
		$avisos[] = $idimp === 0 ? 'Vuelve a imprimir según la impresora de cada sección.' : 'Manda sobre la impresora de la sección: todo lo de ese tipo de consumo sale en ' . $nuevo . '.';
	} elseif ($destino === 'seccion') {
		$tcs = array();
		foreach ($aiOpciones($bd, $s, 'tipo_consumo') as $tc) { if ($tc['imp'] !== 0) { $tcs[] = $tc['nombre']; } }
		if ($tcs) { $avisos[] = 'Ojo: ' . implode(', ', $tcs) . ' tiene su propia impresora y manda sobre la sección.'; }
	} elseif ($destino === 'seccion_segunda' && $idimp !== 0) {
		$avisos[] = 'Además de su impresora principal, también imprime en ' . $nuevo . '.';
	}
	$norm = array('destino' => $destino, 'ids' => $ids, 'idimpresora' => $idimp);
	return array(
		'datos' => $norm,
		'plan' => array('destino' => $destino, 'idimpresora' => $idimp, 'cambiar' => $cambiar, 'crear' => $crear),
		'vista_previa' => array('titulo' => 'Cambiar dónde imprime', 'filas' => $filas, 'avisos' => $avisos, 'campos' => (object)array())
	);
};

return array(
	'nombre' => 'asignar_impresora',
	'descripcion' => 'Cambia en qué zona de despacho (impresora) se imprime cada cosa, Configuraciones > DESPACHO E IMPRESORAS. '
		. 'destino "seccion": la impresora de una o varias secciones de la carta (ids de listar_secciones). '
		. '"seccion_segunda": una segunda impresora para la sección. "tipo_consumo": impresora por canal de consumo '
		. '(listar_tipos_consumo); manda sobre la de la sección. "documento": Otros comprobantes, ids -1 Pre-cuenta, '
		. '-2 Comprobantes, -3 Cierre de caja, -4 Listado de compras, -5 Producción, -6 Distribución, -7 Orden de Pedido. '
		. '"familia_bodega": familias de productos de bodega (ids de ver_impresion_por_destino). '
		. 'idimpresora de listar_impresoras; 0 = Ninguna. Usa ver_impresion_por_destino para saber cómo está ahora.',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'destino' => array('type' => 'string', 'enum' => array_keys($aiDestinos)),
			'ids' => array('type' => 'array', 'items' => array('type' => array('integer', 'string')),
				'description' => 'Uno o varios: secciones, tipos de consumo, comprobantes (-1 a -7) o familias (texto)'),
			'idimpresora' => array('type' => 'integer', 'description' => 'De listar_impresoras; 0 = Ninguna')
		),
		'required' => array('destino', 'ids', 'idimpresora')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'C1');
	},
	'consultas' => array(
		'listar_impresoras' => asisImpConsultaListar(),
		'listar_secciones' => array(
			'descripcion' => 'Secciones de la carta de este local (Entradas, Fondos, Bebidas...).',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) {
				asisQ($bd, 'SELECT idseccion, descripcion FROM seccion WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY sec_orden, idseccion',
					array((int)$s['idorg'], (int)$s['idsede']));
				return array_map(function ($f) { return array('idseccion' => (int)$f['idseccion'], 'descripcion' => $f['descripcion']); }, $bd->fetchAll());
			}
		),
		'listar_tipos_consumo' => array(
			'descripcion' => 'Tipos de consumo de este local (Consumir en el local, Para llevar, Delivery...).',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) {
				asisQ($bd, 'SELECT idtipo_consumo, descripcion FROM tipo_consumo WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY idtipo_consumo',
					array((int)$s['idorg'], (int)$s['idsede']));
				return array_map(function ($f) { return array('idtipo_consumo' => (int)$f['idtipo_consumo'], 'descripcion' => $f['descripcion']); }, $bd->fetchAll());
			}
		),
		'ver_impresion_por_destino' => array(
			'descripcion' => 'A qué impresora va hoy cada sección (y su segunda impresora), cada tipo de consumo, cada comprobante (Otros comprobantes) y cada familia de bodega.',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) use ($aiOpciones) {
				$n = asisImpNombres($bd, $s);
				$lista = function ($destino, $clave) use ($bd, $s, $n, $aiOpciones) {
					$r = array();
					foreach ($aiOpciones($bd, $s, $destino) as $id => $o) { $r[] = array($clave => $id, 'descripcion' => $o['nombre'], 'imprime_en' => asisImpNombre($n, $o['imp'])); }
					return $r;
				};
				$secs = $lista('seccion', 'idseccion');
				$seg = $aiOpciones($bd, $s, 'seccion_segunda');
				foreach ($secs as $i => $x) { $secs[$i]['segunda_impresora'] = asisImpNombre($n, $seg[$x['idseccion']]['imp']); }
				return array('secciones' => $secs, 'tipos_consumo' => $lista('tipo_consumo', 'idtipo_consumo'),
					'documentos' => $lista('documento', 'id'), 'familias_bodega' => $lista('familia_bodega', 'id'));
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
		$o = (int)$s['idorg']; $sd = (int)$s['idsede']; $imp = $p['idimpresora'];
		if ($p['destino'] === 'documento') {
			// upsert por (idorg, idsede, idtipo_otro, estado 0); esalmacen queda en 0 como op 4012. Sin duplicar filas.
			foreach ($p['cambiar'] as $t) {
				asisQ($bd, 'UPDATE conf_print_otros SET idimpresora = ? WHERE idorg = ? AND idsede = ? AND idtipo_otro = ? AND estado = 0', array($imp, $o, $sd, $t));
			}
			foreach ($p['crear'] as $t) {
				asisQ($bd, 'INSERT INTO conf_print_otros (idorg, idsede, idtipo_otro, idimpresora) VALUES (?, ?, ?, ?)', array($o, $sd, $t, $imp));
			}
		} else {
			// tabla, columna y llave de una lista fija por destino, nunca de la IA
			$t = array(
				'seccion'         => array('seccion', 'idimpresora', 'idseccion'),
				'seccion_segunda' => array('seccion', 'idimpresora_otro', 'idseccion'),
				'tipo_consumo'    => array('tipo_consumo', 'idimpresora', 'idtipo_consumo'),
				'familia_bodega'  => array('producto_familia', 'idimpresora', 'idproducto_familia')
			)[$p['destino']];
			$marcas = implode(',', array_fill(0, count($p['cambiar']), '?'));
			asisQ($bd, "UPDATE {$t[0]} SET {$t[1]} = ? WHERE idorg = ? AND idsede = ? AND {$t[2]} IN ($marcas)",
				array_merge(array($imp, $o, $sd), $p['cambiar']));
		}
		$que = $imp === 0 ? 'Listo. Quedó sin impresora.' : 'Listo. Ya se imprime en ' . asisImpNombre(asisImpNombres($bd, $s), $imp) . '.';
		return array('texto' => $que . ' Recarga la página (F5) para que se aplique.', 'refrescar' => 'sistema');
	}
);
