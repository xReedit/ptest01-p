<?php
// Asistente IA - accion inventario: crea o anula un conteo fisico como Inventario > Nuevo conteo / Anular
// (app/page/x-inventario/*, bdphp/log_inventario.php ops crear/anular, migracion 028 sp_inventario_crear).
// Contar, cerrar y aprobar se quedan en la pantalla (lo fisico; aprobar es solo admin y no se deshace): el bot da el
// boton para abrir el conteo y lee el avance y el resultado (como ops listar y rep-resultado).
// Un conteo abierto (borrador o cerrado) por almacen: el SP lanza CONTEO_ABIERTO; aqui se avisa antes.

$invConteo = function ($bd, array $s, $id) {
	if (!(is_int($id) || (is_string($id) && ctype_digit(trim($id)))) || (int)$id <= 0) { return null; }
	asisQ($bd, "SELECT c.idinventario_conteo, c.estado, c.idalmacen, IFNULL(a.descripcion, 'PORCIONES') AS almacen
		FROM inventario_conteo c LEFT JOIN almacen a ON a.idalmacen = c.idalmacen
		WHERE c.idinventario_conteo = ? AND c.idsede = ?", array((int)$id, (int)$s['idsede']));
	$r = $bd->fetchAll();
	return $r ? $r[0] : null;
};

$armar = function ($bd, array $s, array $datos) use ($invConteo) {
	$err = function ($m) { return array('errores' => array($m)); };
	$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
	$op = isset($datos['operacion']) && is_string($datos['operacion']) ? $datos['operacion'] : '';
	if ($op === 'anular') {
		$c = $invConteo($bd, $s, isset($datos['idconteo']) ? $datos['idconteo'] : null);
		if ($c === null) { return $err('No encontré ese conteo. Usa listar_conteos.'); }
		if (!in_array($c['estado'], array('borrador', 'cerrado'), true)) { return $err("Ese conteo ya está {$c['estado']}: no se puede anular."); }
		return array('datos' => array('operacion' => 'anular', 'idconteo' => (int)$c['idinventario_conteo']), 'plan' => array('c' => $c),
			'vista_previa' => array('titulo' => 'Anular conteo', 'filas' => array(array('Conteo', '#' . $c['idinventario_conteo'] . ' de ' . $c['almacen'] . ' → se anula')),
				'avisos' => array('Lo contado se descarta y el stock no cambia. Luego puedes crear otro conteo de ese almacén.'), 'campos' => (object)array()));
	}
	if ($op !== 'crear') { return $err('¿Crear un conteo nuevo o anular uno?'); }

	$porciones = !empty($datos['porciones']);
	$alm = null; $fam = null;
	if (!$porciones) {
		$id = isset($datos['idalmacen']) ? $datos['idalmacen'] : null;
		if ((is_int($id) || (is_string($id) && ctype_digit(trim($id)))) && (int)$id > 0) {
			asisQ($bd, 'SELECT idalmacen, descripcion FROM almacen WHERE idalmacen = ? AND idorg = ? AND idsede = ? AND estado = 0', array((int)$id, $o, $sd));
			$r = $bd->fetchAll(); $alm = $r ? $r[0] : null;
		}
		if ($alm === null) { return $err('¿Qué almacén cuentas? Usa listar_almacenes (o porciones = true para contar las porciones de cocina).'); }
		if (isset($datos['idproducto_familia']) && $datos['idproducto_familia'] !== '' && $datos['idproducto_familia'] !== null) {
			asisQ($bd, 'SELECT idproducto_familia, descripcion FROM producto_familia WHERE idproducto_familia = ? AND idsede = ? AND estado = 0',
				array((string)$datos['idproducto_familia'], $sd));
			$r = $bd->fetchAll(); $fam = $r ? $r[0] : null;
			if ($fam === null) { return $err('No encontré esa familia. Usa listar_familias.'); }
		}
	}
	$idalm = $porciones ? 0 : (int)$alm['idalmacen'];
	$nomAlm = $porciones ? 'PORCIONES (cocina)' : $alm['descripcion'];
	asisQ($bd, "SELECT idinventario_conteo FROM inventario_conteo WHERE idsede = ? AND IFNULL(idalmacen, 0) = ? AND estado IN ('borrador', 'cerrado') LIMIT 1", array($sd, $idalm));
	$abierto = $bd->fetchAll();
	if ($abierto) { return $err("Ya hay un conteo abierto de $nomAlm (#{$abierto[0]['idinventario_conteo']}): termínalo o anúlalo primero."); }
	// cuantos items congela el conteo (mismo criterio que sp_inventario_crear: stock activo del almacen / porciones activas)
	if ($porciones) {
		asisQ($bd, 'SELECT COUNT(*) FROM porcion WHERE idsede = ? AND estado = 0', array($sd));
	} else {
		asisQ($bd, 'SELECT COUNT(*) FROM producto_stock ps JOIN producto p ON p.idproducto = ps.idproducto
			WHERE ps.idalmacen = ? AND ps.estado = 0 AND p.estado = 0' . ($fam ? ' AND p.idproducto_familia = ?' : ''),
			$fam ? array($idalm, $fam['idproducto_familia']) : array($idalm));
	}
	$n = (int)$bd->fetchColumn();
	if ($n === 0) { return $err("En $nomAlm no hay nada que contar."); }
	$ciego = !isset($datos['ciego']) || $datos['ciego'] !== false;
	$obs = '';
	if (isset($datos['obs']) && $datos['obs'] !== null) {
		$obs = is_string($datos['obs']) ? trim(preg_replace('/\s+/u', ' ', $datos['obs'])) : '';
		if (asisTextoSeguro($obs) === null || mb_strlen($obs, 'UTF-8') > 250) { return $err('La observación: máximo 250 letras y sin los signos < > " `.'); }
	}
	$filas = array(array('Almacén', $nomAlm), array('Familia', $fam ? $fam['descripcion'] : 'TODAS'), array('Se cuentan', "$n " . ($porciones ? ($n === 1 ? 'porción' : 'porciones') : ($n === 1 ? 'producto' : 'productos'))),
		array('Conteo ciego', $ciego ? 'Sí: quien cuenta no ve el stock del sistema' : 'No: se ve el stock del sistema'));
	if ($obs !== '') { $filas[] = array('Observación', $obs); }
	$norm = array('operacion' => 'crear', 'ciego' => $ciego);
	if ($porciones) { $norm['porciones'] = true; } else { $norm['idalmacen'] = $idalm; }
	if ($fam) { $norm['idproducto_familia'] = $fam['idproducto_familia']; }
	if ($obs !== '') { $norm['obs'] = $obs; }
	return array('datos' => $norm, 'plan' => array('idalmacen' => $idalm, 'idfamilia' => $fam ? $fam['idproducto_familia'] : '', 'ciego' => $ciego ? 1 : 0, 'obs' => $obs, 'n' => $n, 'nombre' => $nomAlm),
		'vista_previa' => array('titulo' => 'Nuevo conteo de inventario', 'filas' => $filas,
			'avisos' => array('Mientras dure el conteo el almacén queda tomado: no se puede abrir otro conteo de ese almacén',
				'Cuenta cuando haya poco movimiento y cierra apenas termines: lo que se venda entre contar y cerrar sale como sobrante'),
			'campos' => (object)array()));
};

return array(
	'nombre' => 'inventario',
	'descripcion' => 'Inventario (conteo físico del stock). operacion "crear": abre un conteo de un almacén (idalmacen de '
		. 'listar_almacenes; o porciones = true para las porciones de cocina), opcional solo una familia (listar_familias) y '
		. 'ciego (por defecto true: quien cuenta no ve el stock del sistema). "anular": idconteo (borrador o cerrado). Contar, '
		. 'cerrar y aprobar se hacen en la pantalla Inventario: después de crear, explica los pasos. Con listar_conteos ves el avance '
		. 'y con ver_resultado_conteo las diferencias de un conteo cerrado o aprobado (faltantes y sobrantes en soles).',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'operacion' => array('type' => 'string', 'enum' => array('crear', 'anular')),
			'idalmacen' => array('type' => 'integer'),
			'porciones' => array('type' => 'boolean', 'description' => 'true = contar las porciones de cocina'),
			'idproducto_familia' => array('type' => 'string', 'description' => 'opcional: solo esa familia (listar_familias)'),
			'ciego' => array('type' => 'boolean'),
			'obs' => array('type' => 'string'),
			'idconteo' => array('type' => 'integer', 'description' => 'anular: de listar_conteos')
		),
		'required' => array('operacion')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'B7');
	},
	'consultas' => array(
		// copia exacta de agregar_producto_almacen.php (una consulta repetida entre acciones debe ser la misma)
		'listar_almacenes' => array(
			'descripcion' => 'Almacenes de este local. bodega = true: lo que entra ahí también se vende en la carta.',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) {
				asisQ($bd, 'SELECT idalmacen, descripcion, bodega FROM almacen WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY idalmacen',
					array((int)$s['idorg'], (int)$s['idsede']));
				$r = array();
				foreach ($bd->fetchAll() as $f) {
					$r[] = array('idalmacen' => (int)$f['idalmacen'], 'descripcion' => $f['descripcion'], 'bodega' => (int)$f['bodega'] === 1);
				}
				return $r;
			}
		),
		// copia exacta de agregar_producto_almacen.php
		'listar_familias' => array(
			'descripcion' => 'Familias de productos de este local (Bebidas, Abarrotes...).',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) {
				asisQ($bd, 'SELECT idproducto_familia, descripcion FROM producto_familia WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY descripcion',
					array((int)$s['idorg'], (int)$s['idsede']));
				$r = array();
				foreach ($bd->fetchAll() as $f) { $r[] = array('idproducto_familia' => $f['idproducto_familia'], 'descripcion' => $f['descripcion']); }
				return $r;
			}
		),
		'listar_conteos' => array(
			'descripcion' => 'Últimos conteos de inventario del local: estado (borrador = contando, cerrado = por aprobar, aprobado, anulado) y avance.',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) {
				asisQ($bd, "SELECT c.idinventario_conteo, IFNULL(a.descripcion, 'PORCIONES') AS almacen, IFNULL(pf.descripcion, 'TODAS') AS familia, c.estado,
						DATE_FORMAT(c.fecha_crea, '%d/%m/%Y') AS fecha,
						(SELECT COUNT(*) FROM inventario_conteo_detalle d WHERE d.idinventario_conteo = c.idinventario_conteo) AS items,
						(SELECT COUNT(*) FROM inventario_conteo_detalle d WHERE d.idinventario_conteo = c.idinventario_conteo AND d.contado IS NOT NULL) AS contados
					FROM inventario_conteo c LEFT JOIN almacen a ON a.idalmacen = c.idalmacen
					LEFT JOIN producto_familia pf ON pf.idproducto_familia = c.idproducto_familia AND pf.idsede = c.idsede
					WHERE c.idsede = ? ORDER BY c.idinventario_conteo DESC LIMIT 10", array((int)$s['idsede']));
				return array_map(function ($f) {
					return array('idconteo' => (int)$f['idinventario_conteo'], 'almacen' => $f['almacen'], 'familia' => $f['familia'], 'estado' => $f['estado'],
						'fecha' => $f['fecha'], 'contados' => (int)$f['contados'] . ' de ' . (int)$f['items']);
				}, $bd->fetchAll());
			}
		),
		'ver_resultado_conteo' => array(
			'descripcion' => 'Resultado de un conteo cerrado o aprobado: exactitud, faltante y sobrante en soles y las 10 diferencias más grandes.',
			'esquema' => array('type' => 'object', 'properties' => array('idconteo' => array('type' => 'integer')), 'required' => array('idconteo')),
			'fn' => function ($bd, array $s, array $args) use ($invConteo) {
				$c = $invConteo($bd, $s, isset($args['idconteo']) ? $args['idconteo'] : null);
				if ($c === null) { return array('error' => 'No encontré ese conteo.'); }
				if (!in_array($c['estado'], array('cerrado', 'aprobado'), true)) { return array('error' => 'El resultado sale cuando el conteo está cerrado o aprobado.'); }
				// como log_inventario.php op rep-resultado
				asisQ($bd, 'SELECT descripcion, unidad, stock_cierre + 0 AS sistema, contado + 0 AS contado, (contado - stock_cierre) + 0 AS dif,
						ROUND((contado - stock_cierre) * costo_unit, 2) + 0 AS soles, costo_unit + 0 AS costo
					FROM inventario_conteo_detalle WHERE idinventario_conteo = ? AND contado IS NOT NULL
					ORDER BY ABS(contado - stock_cierre) * costo_unit DESC, ABS(contado - stock_cierre) DESC', array((int)$c['idinventario_conteo']));
				$f = $bd->fetchAll();
				$falt = 0; $sobr = 0; $conDif = 0; $top = array();
				foreach ($f as $x) {
					if (abs((float)$x['dif']) <= 0.00001) { continue; }
					$conDif++;
					if ((float)$x['dif'] < 0) { $falt += abs((float)$x['soles']); } else { $sobr += (float)$x['soles']; }
					if (count($top) < 10) { $top[] = array('producto' => $x['descripcion'], 'sistema' => (float)$x['sistema'], 'contado' => (float)$x['contado'],
						'diferencia' => (float)$x['dif'] . ' ' . ($x['unidad'] ? $x['unidad'] : 'UND'), 'soles' => (float)$x['soles'], 'sin_costo' => (float)$x['costo'] <= 0); }
				}
				return array('conteo' => (int)$c['idinventario_conteo'], 'almacen' => $c['almacen'], 'estado' => $c['estado'], 'contados' => count($f),
					'exactitud' => count($f) ? round(100 * (count($f) - $conDif) / count($f), 1) . '%' : '0%',
					'faltante_soles' => round($falt, 2), 'sobrante_soles' => round($sobr, 2), 'mayores_diferencias' => $top);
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
		if ($datos['operacion'] === 'anular') {
			// como log_inventario.php op anular
			asisQ($bd, "UPDATE inventario_conteo SET estado = 'anulado', idusuario_anula = ?, fecha_anula = NOW()
				WHERE idinventario_conteo = ? AND idsede = ? AND estado IN ('borrador', 'cerrado')",
				array((int)$s['idusuario'], (int)$p['c']['idinventario_conteo'], (int)$s['idsede']));
			return array('texto' => "Listo. El conteo #{$p['c']['idinventario_conteo']} de {$p['c']['almacen']} quedó anulado; el stock no cambió.");
		}
		try {
			asisCall($bd, 'CALL sp_inventario_crear(?, ?, ?, ?, ?, ?, ?, @asis_conteo)',
				array((int)$s['idorg'], (int)$s['idsede'], $p['idalmacen'], $p['idfamilia'], $p['ciego'], $p['obs'], (int)$s['idusuario']));
		} catch (Exception $e) {
			if (strpos($e->getMessage(), 'CONTEO_ABIERTO') !== false) { throw new AsisError("Otra persona acaba de abrir un conteo de {$p['nombre']}."); }
			throw $e;
		}
		asisQ($bd, 'SELECT @asis_conteo');
		$id = (int)$bd->fetchColumn();
		return array('texto' => "Listo. Se abrió el conteo #$id de {$p['nombre']} con {$p['n']} " . ($p['idalmacen'] ? 'productos' : 'porciones') . '. Ahora:'
				. ' 1) Pulsa "Abrir el conteo" aquí abajo (o entra a Inventario y pulsa Contar).'
				. ' 2) Escribe la cantidad que hay de cada producto y pasa a la siguiente fila con Enter: cada fila se guarda sola. Si no hay nada, escribe 0; lo que dejes vacío no se ajusta.'
				. ' 3) Al terminar pulsa Cerrar conteo.'
				. ' 4) Un administrador entra a Revisar / Aprobar, ve las diferencias y pulsa Aprobar y aplicar ajustes: ahí el stock queda igual a lo contado.'
				. ' Pueden contar varias personas a la vez, cada una filtrando por sección.',
			'enlaces' => array(array('texto' => 'Abrir el conteo', 'ruta' => "#/inventario?conteo=$id")));
	}
);
