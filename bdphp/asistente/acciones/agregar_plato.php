<?php
// Asistente IA - accion agregar_plato: agrega un plato a una carta del local, igual que "nuevo item" de
// log.php op 204002 (item + carta_lista) y, si hace falta, crea la seccion como op 204 (seccion nueva con la
// primera impresora, como app/page/x-carta.html xGuardarCambios). Contrato: plan del asistente, "Contrato de una accion".
// Tablas latin1: un caracter fuera de latin1 se guarda como '?', igual que en la pantalla.

// numero entero positivo (12 o "12"); null si no
$asisEntero = function ($v) {
	if (is_int($v)) { return $v > 0 ? $v : null; }
	if (is_string($v) && preg_match('/^\s*[1-9]\d{0,9}\s*$/', $v)) { return (int)trim($v); }
	return null;
};
// texto del usuario: sin espacios al borde ni dobles, en mayusculas (como guarda la pantalla)
$asisTexto = function ($v) {
	if (!is_string($v) && !is_int($v) && !is_float($v)) { return ''; }
	return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string)$v)), 'UTF-8');
};
$asisSoles = function ($v) {
	return is_numeric($v) ? number_format((float)$v, 2, '.', '') : (string)$v;
};

$listarCartas = function ($bd, array $s) {
	asisQ($bd, 'SELECT c.idcarta, cat.descripcion AS categoria FROM carta c
		JOIN categoria cat ON cat.idcategoria = c.idcategoria
		WHERE c.idorg = ? AND c.idsede = ? AND c.estado = 0 ORDER BY c.idcarta',
		array((int)$s['idorg'], (int)$s['idsede']));
	$r = array();
	foreach ($bd->fetchAll() as $f) { $r[] = array('idcarta' => (int)$f['idcarta'], 'categoria' => $f['categoria']); }
	return $r;
};

// Valida y arma todo. Devuelve {errores} o {datos (normalizados), plan (para ejecutar), vista_previa}.
$armar = function ($bd, array $s, array $datos) use ($asisEntero, $asisTexto, $asisSoles, $listarCartas) {
	$err = function ($m) { return array('errores' => array($m)); };
	$o = (int)$s['idorg']; $sd = (int)$s['idsede'];

	$nombre = $asisTexto(isset($datos['nombre']) ? $datos['nombre'] : '');
	if ($nombre === '') { return $err('Falta el nombre del plato.'); }
	if (mb_strlen($nombre, 'UTF-8') > 80) { return $err('El nombre es muy largo (máximo 80 letras).'); }

	$precio = asisNum(isset($datos['precio']) ? $datos['precio'] : null);
	if ($precio === null || $precio <= 0 || $precio >= 1000000) { return $err('El precio no es válido.'); }
	$precio = number_format($precio, 2, '.', '');

	$stockIn = isset($datos['stock']) ? $datos['stock'] : 'ND';
	if (is_string($stockIn) && strtoupper(trim($stockIn)) === 'ND') {
		$stock = 'ND';
	} else {
		$n = asisNum($stockIn);
		if ($n === null || floor($n) !== $n || $n > 9999999) { return $err('La cantidad no es válida: pon un número entero o déjala sin límite.'); }
		$stock = (string)(int)$n;
	}

	$detalle = trim(preg_replace('/\s+/u', ' ', (string)(isset($datos['descripcion']) && is_string($datos['descripcion']) ? $datos['descripcion'] : '')));
	if (mb_strlen($detalle, 'UTF-8') > 255) { return $err('La descripción es muy larga (máximo 255 letras).'); }

	// carta: la indicada (de esta sede) o la unica que hay
	$cartas = $listarCartas($bd, $s);
	if (!$cartas) { return $err('Tu local todavía no tiene carta. Créala primero en Elaborar carta.'); }
	$carta = null;
	if (isset($datos['idcarta']) && $datos['idcarta'] !== '' && $datos['idcarta'] !== null) {
		$id = $asisEntero($datos['idcarta']);
		foreach ($cartas as $x) { if ($x['idcarta'] === $id) { $carta = $x; } }
		if ($carta === null) { return $err('No encontré esa carta en tu local.'); }
	} elseif (count($cartas) === 1) {
		$carta = $cartas[0];
	} else {
		return $err('¿En qué carta? Usa listar_cartas.');
	}

	// seccion: idseccion de esta sede, o seccion_nueva (si ya existe con ese nombre, se usa la existente)
	$seccion = null; $secNueva = null;
	$tieneId = isset($datos['idseccion']) && $datos['idseccion'] !== '' && $datos['idseccion'] !== null;
	if ($tieneId) {
		$id = $asisEntero($datos['idseccion']);
		if ($id !== null) {
			asisQ($bd, 'SELECT idseccion, descripcion, sec_orden FROM seccion WHERE idseccion = ? AND idorg = ? AND idsede = ? AND estado = 0',
				array($id, $o, $sd));
			$r = $bd->fetchAll();
			if ($r) { $seccion = $r[0]; }
		}
		if ($seccion === null) { return $err('No encontré esa sección en tu local.'); }
	} else {
		$secNueva = $asisTexto(isset($datos['seccion_nueva']) ? $datos['seccion_nueva'] : '');
		if ($secNueva === '') { return $err('¿En qué sección va? Usa listar_secciones o dime el nombre de una nueva.'); }
		if (mb_strlen($secNueva, 'UTF-8') > 80) { return $err('El nombre de la sección es muy largo (máximo 80 letras).'); }
		// collation _ci: no distingue mayusculas
		asisQ($bd, 'SELECT idseccion, descripcion, sec_orden FROM seccion WHERE idorg = ? AND idsede = ? AND estado = 0 AND TRIM(descripcion) = ?
			ORDER BY idseccion LIMIT 1', array($o, $sd, $secNueva));
		$r = $bd->fetchAll();
		if ($r) { $seccion = $r[0]; $secNueva = null; }
	}

	// mismo nombre ya en esta carta (con cualquier item de la sede con ese nombre)
	asisQ($bd, 'SELECT cl.precio FROM carta_lista cl JOIN item i ON i.iditem = cl.iditem
		WHERE cl.idcarta = ? AND i.idorg = ? AND i.idsede = ? AND i.descripcion = ? LIMIT 1',
		array($carta['idcarta'], $o, $sd, $nombre));
	$r = $bd->fetchAll();
	if ($r) { return $err('Ya está en la carta a S/ ' . $asisSoles($r[0]['precio']) . '.'); }

	// item existente con ese nombre: se reutiliza (no se crea otro ni se modifica)
	asisQ($bd, 'SELECT iditem FROM item WHERE idorg = ? AND idsede = ? AND descripcion = ? AND estado = 0 ORDER BY iditem LIMIT 1',
		array($o, $sd, $nombre));
	$r = $bd->fetchAll();
	$iditem = $r ? (int)$r[0]['iditem'] : null;
	$avisos = $iditem !== null ? array('Ya existía; se agrega a esta carta.') : array();

	$norm = array('nombre' => $nombre, 'precio' => $precio, 'idcarta' => $carta['idcarta'], 'stock' => $stock);
	if ($seccion !== null) { $norm['idseccion'] = (int)$seccion['idseccion']; } else { $norm['seccion_nueva'] = $secNueva; }
	if ($detalle !== '') { $norm['descripcion'] = $detalle; }

	$filas = array(
		array('Plato', $nombre),
		array('Precio', 'S/ ' . $precio),
		array('Carta', $carta['categoria']),
		array('Sección', $seccion !== null ? $seccion['descripcion'] : $secNueva . ' (nueva)'),
		array('Stock', $stock === 'ND' ? 'Sin límite' : $stock)
	);
	if ($detalle !== '') { $filas[] = array('Descripción', $detalle); }

	return array(
		'datos' => $norm,
		'plan' => array('nombre' => $nombre, 'precio' => $precio, 'stock' => $stock, 'detalle' => $detalle,
			'idcarta' => $carta['idcarta'], 'seccion' => $seccion, 'seccion_nueva' => $secNueva, 'iditem' => $iditem),
		'vista_previa' => array('titulo' => 'Agregar plato a la carta', 'filas' => $filas, 'avisos' => $avisos, 'campos' => (object)array())
	);
};

// seccion nueva como op 204: impresora de la primera seccion activa (si no hay, la primera impresora), orden al final
$crearSeccion = function ($bd, array $s, string $descripcion) {
	$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
	asisQ($bd, 'SELECT idimpresora FROM seccion WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY sec_orden, idseccion LIMIT 1', array($o, $sd));
	$r = $bd->fetchAll();
	if ($r) {
		$idimpresora = (int)$r[0]['idimpresora'];
	} else {
		asisQ($bd, 'SELECT idimpresora FROM impresora WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY idimpresora LIMIT 1', array($o, $sd));
		$r = $bd->fetchAll();
		$idimpresora = $r ? (int)$r[0]['idimpresora'] : 0;
	}
	asisQ($bd, 'SELECT COALESCE(MAX(sec_orden), 0) + 1 FROM seccion WHERE idorg = ? AND idsede = ?', array($o, $sd));
	$orden = (int)$bd->fetchColumn();
	asisQ($bd, "INSERT INTO seccion (idorg, idsede, descripcion, idimpresora, sec_orden, img) VALUES (?, ?, ?, ?, ?, '')",
		array($o, $sd, $descripcion, $idimpresora, $orden));
	return array('idseccion' => (int)$bd->lastInsertId(), 'sec_orden' => $orden);
};

return array(
	'nombre' => 'agregar_plato',
	'descripcion' => 'Agrega un plato (o bebida) a la carta de este local. Pide el nombre y el precio. Si el local tiene '
		. 'más de una carta pregunta en cuál (usa listar_cartas). Pregunta en qué sección va (usa listar_secciones); si es '
		. 'una sección que no existe, mándala en "seccion_nueva". La descripción es opcional. El stock es opcional: un número '
		. 'de porciones o "ND" para sin límite (por defecto sin límite). Antes puedes usar buscar_plato para ver si ya existe.',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'nombre' => array('type' => 'string', 'description' => 'Nombre del plato'),
			'precio' => array('type' => array('string', 'number'), 'description' => 'Precio en soles, por ejemplo 18.50'),
			'idcarta' => array('type' => 'integer', 'description' => 'De listar_cartas. Opcional si el local tiene una sola carta'),
			'idseccion' => array('type' => 'integer', 'description' => 'De listar_secciones'),
			'seccion_nueva' => array('type' => 'string', 'description' => 'Nombre de una sección nueva (solo si no va en una existente)'),
			'descripcion' => array('type' => 'string', 'description' => 'Opcional'),
			'stock' => array('type' => array('string', 'integer'), 'description' => 'Porciones disponibles o "ND" (sin límite). Por defecto "ND"')
		),
		'required' => array('nombre', 'precio')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'A1');
	},
	'consultas' => array(
		'listar_cartas' => array(
			'descripcion' => 'Cartas de este local (una por categoría, por ejemplo Día / Noche).',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) use ($listarCartas) { return $listarCartas($bd, $s); }
		),
		'listar_secciones' => array(
			'descripcion' => 'Secciones de la carta de este local (Entradas, Fondos, Bebidas...).',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) {
				asisQ($bd, 'SELECT idseccion, descripcion FROM seccion WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY sec_orden, idseccion',
					array((int)$s['idorg'], (int)$s['idsede']));
				$r = array();
				foreach ($bd->fetchAll() as $f) { $r[] = array('idseccion' => (int)$f['idseccion'], 'descripcion' => $f['descripcion']); }
				return $r;
			}
		),
		'buscar_plato' => array(
			'descripcion' => 'Busca platos de este local por nombre (máximo 10) y dice en qué cartas están.',
			'esquema' => array('type' => 'object', 'properties' => array('texto' => array('type' => 'string')), 'required' => array('texto')),
			'fn' => function ($bd, array $s, array $args) {
				$t = trim((string)(isset($args['texto']) && is_string($args['texto']) ? $args['texto'] : ''));
				if ($t === '') { return array(); }
				$like = '%' . addcslashes(mb_substr($t, 0, 80, 'UTF-8'), '%_\\') . '%';
				asisQ($bd, 'SELECT iditem, descripcion, precio FROM item WHERE idorg = ? AND idsede = ? AND estado = 0 AND descripcion LIKE ?
					ORDER BY descripcion LIMIT 10', array((int)$s['idorg'], (int)$s['idsede'], $like));
				$items = $bd->fetchAll();
				$r = array();
				foreach ($items as $f) {
					asisQ($bd, 'SELECT DISTINCT idcarta FROM carta_lista WHERE iditem = ? ORDER BY idcarta', array((int)$f['iditem']));
					$cartas = array_map(function ($x) { return (int)$x['idcarta']; }, $bd->fetchAll());
					$r[] = array('iditem' => (int)$f['iditem'], 'descripcion' => $f['descripcion'], 'precio' => $f['precio'], 'en_cartas' => $cartas);
				}
				return $r;
			}
		)
	),
	'validar' => function ($bd, array $s, array $datos) use ($armar) {
		$r = $armar($bd, $s, $datos);
		if (isset($r['errores'])) { return array('errores' => $r['errores']); }
		return array('datos' => $r['datos'], 'vista_previa' => $r['vista_previa']);
	},
	'ejecutar' => function ($bd, array $s, array $datos, array $extra) use ($armar, $crearSeccion) {
		$r = $armar($bd, $s, $datos);
		if (isset($r['errores'])) { throw new AsisError($r['errores'][0]); }
		$p = $r['plan'];
		$o = (int)$s['idorg']; $sd = (int)$s['idsede'];

		$sec = $p['seccion'] !== null
			? array('idseccion' => (int)$p['seccion']['idseccion'], 'sec_orden' => (int)$p['seccion']['sec_orden'])
			: $crearSeccion($bd, $s, $p['seccion_nueva']);

		$iditem = $p['iditem'];
		if ($iditem === null) {
			// costo y subitem_cant_select: NOT NULL sin default; la pantalla los deja al implicito ('' y 0)
			asisQ($bd, "INSERT INTO item (idorg, idsede, descripcion, precio, costo, detalle, img, subitem_cant_select) VALUES (?, ?, ?, ?, '', ?, '', 0)",
				array($o, $sd, $p['nombre'], $p['precio'], $p['detalle']));
			$iditem = (int)$bd->lastInsertId();
		}

		// misma clave que la pantalla: concatenacion de textos
		$idcartaLista = (string)$o . $sd . $p['idcarta'] . $sec['idseccion'] . $iditem;
		// contexto del trigger carta_stock_historial_au (migracion 021): cambio desde elaborar carta = AJUSTE
		asisQ($bd, "SET @stk_ctx_tipo = 'AJUSTE', @stk_ctx_idusuario = ?", array((int)$s['idusuario']));
		try {
			asisQ($bd, 'INSERT INTO carta_lista (idcarta_lista, idcarta, idseccion, iditem, precio, cantidad, cant_preparado, sec_orden)
				VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
				array($idcartaLista, $p['idcarta'], $sec['idseccion'], $iditem, $p['precio'], $p['stock'], $p['stock'], $sec['sec_orden']));
		} finally {
			asisQ($bd, 'SET @stk_ctx_tipo = NULL, @stk_ctx_idusuario = NULL');
		}
		return array('texto' => "Listo. {$p['nombre']} ya está en la carta a S/ {$p['precio']}.", 'refrescar' => 'carta');
	}
);
