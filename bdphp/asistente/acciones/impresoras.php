<?php
// Asistente IA - accion impresoras: agrega, cambia o quita zonas de despacho (impresora con local = 0) y marca
// "Imprimir una copia en la impresora local", como Configuraciones > DESPACHO E IMPRESORAS
// (x-configuraciones.html: xAddImpresora -> ManejoBD_IUD tb=impresora; xModBlur -> log.php op 2106; papel -> op 40102;
// borrar -> estado = 1; printCopialocalAll -> op -1051). Contrato: plan del asistente, "Contrato de una accion".
// La IP NO pasa por la IA: se escribe en la tarjeta (vista_previa.campos) y llega en $extra['ip'].
// ponytail: fuera de alcance las impresoras locales (se asignan por computadora) y el boton Test Impresion.

require_once __DIR__ . '/../_impresoras.php';

// nombre para la IA => columna, min, max, etiqueta (enteros)
$impNum = array(
	'minutos'          => array('minutos_pedido', 0, 60, 'Minutos para despachar'),
	'copias'           => array('num_copias', 0, 5, 'Copias'),
	'tamano_letra'     => array('var_size_font', 0, 3, 'Tamaño de letra'),
	'margen_izquierda' => array('var_margen_iz', 0, 80, 'Margen izquierdo')
);
$impErr = function ($m) { return array('errores' => array($m)); };

// nombre de la zona: mayusculas, 50, sin parecer IP ni ruta (la IA lo repite y no debe mostrar direcciones)
$impNombre = function ($v): array {
	$des = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', is_string($v) ? $v : '')), 'UTF-8');
	if ($des === '') { return array(null, 'Falta el nombre de la zona de despacho (por ejemplo COCINA).'); }
	if (asisTextoSeguro($des) === null) { return array(null, 'Nombre de la zona de despacho: sin los signos < > " `.'); }
	if (mb_strlen($des, 'UTF-8') > 50) { return array(null, 'El nombre es muy largo (máximo 50 letras).'); }
	if (preg_match('/\d{1,3}(\.\d{1,3}){3}|[\/\\\\]/', $des)) { return array(null, 'El nombre no puede ser una IP ni una ruta. La IP se escribe al confirmar.'); }
	return array($des, null);
};

// otra impresora activa de la sede con el mismo nombre (zonas y locales)
$impDuplicada = function ($bd, array $s, string $des, int $salvo): bool {
	asisQ($bd, 'SELECT 1 FROM impresora WHERE idorg = ? AND idsede = ? AND estado = 0 AND UPPER(TRIM(descripcion)) = ? AND idimpresora <> ? LIMIT 1',
		array((int)$s['idorg'], (int)$s['idsede'], $des, $salvo));
	return (bool)$bd->fetchAll();
};

// lee los campos numericos y papel; $actual null = agregar (faltantes van en 0 / 80mm)
$impCampos = function (array $datos, ?array $actual) use ($impNum, $impErr) {
	$cambios = array(); $filas = array(); $norm = array();
	foreach ($impNum as $k => $c) {
		if (!array_key_exists($k, $datos) || $datos[$k] === null) {
			if ($actual === null) { $cambios[$c[0]] = $k === 'minutos' ? '0' : 0; }
			continue;
		}
		$n = asisNum($datos[$k]);
		if ($n === null || $n != floor($n) || $n < $c[1] || $n > $c[2]) { return $impErr("{$c[3]}: un número entero de {$c[1]} a {$c[2]}."); }
		$n = (int)$n; $norm[$k] = $n;
		$antes = $actual === null ? null : $actual[$k];
		if ($antes === $n) { continue; }
		$cambios[$c[0]] = $k === 'minutos' ? (string)$n : $n; // minutos_pedido es texto
		$filas[] = array($c[3], $antes === null ? (string)$n : "$antes → $n");
	}
	if (array_key_exists('papel', $datos) && $datos['papel'] !== null) {
		$p = is_string($datos['papel']) ? str_replace(' ', '', strtolower(trim($datos['papel']))) : '';
		if (!isset(ASIS_IMP_PAPEL[$p])) { return $impErr('Papel: 80mm o 58mm.'); }
		$norm['papel'] = $p;
		$antes = $actual === null ? null : $actual['papel'];
		if ($antes !== $p) { $cambios['papel_size'] = ASIS_IMP_PAPEL[$p]; $filas[] = array('Papel', $antes === null ? $p : "$antes → $p"); }
	} elseif ($actual === null) { $cambios['papel_size'] = 0; }
	return array('cambios' => $cambios, 'filas' => $filas, 'norm' => $norm);
};

$campoIp = array('ip' => array('tipo' => 'text', 'etiqueta' => 'IP o ruta de la impresora', 'max' => 50));

$armarAgregar = function ($bd, array $s, array $datos) use ($impNombre, $impDuplicada, $impCampos, $impErr, $campoIp) {
	list($des, $e) = $impNombre(isset($datos['descripcion']) ? $datos['descripcion'] : '');
	if ($e !== null) { return $impErr($e); }
	if ($impDuplicada($bd, $s, $des, 0)) { return $impErr("Ya existe la impresora $des en tu local."); }
	$c = $impCampos($datos, null);
	if (isset($c['errores'])) { return $c; }
	$v = $c['cambios'];
	$filas = array(array('Zona de despacho', $des), array('Minutos para despachar', $v['minutos_pedido']), array('Copias', (string)$v['num_copias']),
		array('Tamaño de letra', (string)$v['var_size_font']), array('Margen izquierdo', (string)$v['var_margen_iz']),
		array('Papel', asisImpPapelTexto($v['papel_size'])));
	return array(
		'datos' => array_merge(array('operacion' => 'agregar', 'descripcion' => $des), $c['norm']),
		'plan' => array('descripcion' => $des, 'valores' => $v),
		'vista_previa' => array('titulo' => 'Agregar impresora', 'filas' => $filas,
			'avisos' => array('Escribe abajo la IP o ruta de la impresora. Para que imprima, asígnala a las secciones.'), 'campos' => $campoIp)
	);
};

$armarCambiar = function ($bd, array $s, array $datos) use ($impNombre, $impDuplicada, $impCampos, $impErr, $campoIp) {
	$id = asisImpEntero(isset($datos['id']) ? $datos['id'] : null);
	$zonas = asisImpZonas($bd, $s);
	if ($id === null || !isset($zonas[$id])) { return $impErr('No encontré esa impresora en tu local. Usa listar_impresoras.'); }
	$actual = $zonas[$id];
	$c = $impCampos($datos, $actual);
	if (isset($c['errores'])) { return $c; }
	$cambios = $c['cambios']; $filas = $c['filas']; $norm = array_merge(array('operacion' => 'cambiar', 'id' => $id), $c['norm']);
	if (array_key_exists('descripcion', $datos) && $datos['descripcion'] !== null) {
		list($des, $e) = $impNombre($datos['descripcion']);
		if ($e !== null) { return $impErr($e); }
		$norm['descripcion'] = $des;
		if ($des !== $actual['descripcion']) {
			if ($impDuplicada($bd, $s, $des, $id)) { return $impErr("Ya existe la impresora $des en tu local."); }
			$cambios['descripcion'] = $des;
			array_unshift($filas, array('Nombre', "{$actual['descripcion']} → $des"));
		}
	}
	$ip = isset($datos['cambiar_ip']) && $datos['cambiar_ip'] === true;
	if ($ip) { $norm['cambiar_ip'] = true; $filas[] = array('IP', 'se cambia'); }
	if (count($norm) === 2) { return $impErr('¿Qué quieres cambiar de la impresora? Usa listar_impresoras.'); }
	if (!$cambios && !$ip) { return $impErr('Eso ya está así. No hay nada que cambiar.'); }
	return array(
		'datos' => $norm,
		'plan' => array('id' => $id, 'cambios' => $cambios, 'ip' => $ip),
		'vista_previa' => array('titulo' => 'Cambiar impresora ' . $actual['descripcion'], 'filas' => $filas,
			'avisos' => $ip ? array('Escribe abajo la IP o ruta nueva.') : array(), 'campos' => $ip ? $campoIp : (object)array())
	);
};

// donde se usa la impresora (en palabras); vacio = se puede quitar
$impUsos = function ($bd, array $s, int $id): array {
	$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
	$nombres = function ($sql, $p) use ($bd) {
		asisQ($bd, $sql, $p);
		return array_map(function ($f) { return trim($f['n']); }, $bd->fetchAll());
	};
	$usos = array();
	$l = $nombres('SELECT descripcion AS n FROM seccion WHERE idorg = ? AND idsede = ? AND estado = 0 AND (idimpresora = ? OR idimpresora_otro = ?) ORDER BY descripcion', array($o, $sd, $id, $id));
	if ($l) { $usos[] = 'Secciones: ' . implode(', ', $l); }
	$l = $nombres('SELECT descripcion AS n FROM tipo_consumo WHERE idorg = ? AND idsede = ? AND estado = 0 AND idimpresora = ? ORDER BY descripcion', array($o, $sd, $id));
	if ($l) { $usos[] = 'Tipos de consumo: ' . implode(', ', $l); }
	// idimpresora_otro tambien: log_010.php lo usa para imprimir
	$l = $nombres('SELECT descripcion AS n FROM producto_familia WHERE idorg = ? AND idsede = ? AND estado = 0 AND (idimpresora = ? OR idimpresora_otro = ?) ORDER BY descripcion', array($o, $sd, $id, $id));
	if ($l) { $usos[] = 'Familias de bodega: ' . implode(', ', $l); }
	$l = $nombres('SELECT DISTINCT t.descripcion AS n FROM conf_print_otros c JOIN tipo_otro t ON t.idtipo_otro = c.idtipo_otro
		WHERE c.idorg = ? AND c.idsede = ? AND c.estado = 0 AND c.idimpresora = ? ORDER BY t.idtipo_otro DESC', array($o, $sd, $id));
	if ($l) { $usos[] = 'Otros comprobantes: ' . implode(', ', $l); }
	// TODAS las areas activas de la sede, de los dos modos (numerica y alfanumerica): al cambiar de modo vuelven a valer
	asisQ($bd, 'SELECT titulo, reglas_impresora, idimpresora_precuenta FROM area_mesa WHERE idsede = ? AND estado = 0 ORDER BY idarea_mesa', array($sd));
	$l = array(); $pre = array();
	foreach ($bd->fetchAll() as $a) {
		foreach (asisImpReglas($a['reglas_impresora']) as $r) { if ($r['o'] === $id || $r['d'] === $id) { $l[trim($a['titulo'])] = true; } }
		if ((int)$a['idimpresora_precuenta'] === $id) { $pre[trim($a['titulo'])] = true; } // legacy: hoy se guarda 0
	}
	if ($l) { $usos[] = 'Impresora por área de mesas: ' . implode(', ', array_keys($l)); }
	if ($pre) { $usos[] = 'Pre-cuenta de las áreas: ' . implode(', ', array_keys($pre)); }
	return $usos;
};

$armarQuitar = function ($bd, array $s, array $datos) use ($impUsos, $impErr) {
	$id = asisImpEntero(isset($datos['id']) ? $datos['id'] : null);
	$zonas = asisImpZonas($bd, $s);
	if ($id === null || !isset($zonas[$id])) { return $impErr('No encontré esa impresora en tu local. Usa listar_impresoras.'); }
	$des = $zonas[$id]['descripcion'];
	// el legacy deja ids muertos y la pantalla muestra otra impresora: se bloquea hasta reasignar
	$usos = $impUsos($bd, $s, $id);
	if ($usos) {
		return $impErr("No se puede quitar $des: todavía se usa en " . implode('; ', $usos) . '. Primero pásalas a otra impresora (asignar_impresora o reglas_impresora_area).');
	}
	return array(
		'datos' => array('operacion' => 'quitar', 'id' => $id),
		'plan' => array('id' => $id, 'descripcion' => $des),
		'vista_previa' => array('titulo' => 'Quitar impresora', 'filas' => array(array('Zona de despacho', "$des → se quita")),
			'avisos' => array('Sale de la lista de DESPACHO E IMPRESORAS.'), 'campos' => (object)array())
	);
};

$armarCopia = function ($bd, array $s, array $datos) use ($impErr) {
	$si = isset($datos['si']) ? $datos['si'] : null;
	if (!is_bool($si)) { return $impErr('¿Imprimir una copia en la impresora local: sí o no?'); }
	asisQ($bd, 'SELECT copia_local FROM impresora WHERE idorg = ? AND idsede = ? AND local = 1 AND estado = 0', array((int)$s['idorg'], (int)$s['idsede']));
	$v = array_map(function ($f) { return (int)$f['copia_local']; }, $bd->fetchAll());
	if (!$v) { return $impErr('Tu local no tiene impresoras locales. Se agregan desde cada computadora en DESPACHO E IMPRESORAS > Impresora Local.'); }
	$nuevo = $si ? 1 : 0;
	if (count(array_unique($v)) === 1 && $v[0] === $nuevo) { return $impErr('Eso ya está así. No hay nada que cambiar.'); }
	$antes = count(array_unique($v)) > 1 ? 'En algunas computadoras' : ($v[0] === 1 ? 'Sí' : 'No');
	return array(
		'datos' => array('operacion' => 'copia_local', 'si' => $si),
		'plan' => array('valor' => $nuevo),
		'vista_previa' => array('titulo' => 'Copia en la impresora local',
			'filas' => array(array('Imprimir una copia del pedido en la impresora local', $antes . ' → ' . ($si ? 'Sí' : 'No'))),
			'avisos' => array('Vale para todas las impresoras locales del local (' . count($v) . ').'), 'campos' => (object)array())
	);
};

$armar = function ($bd, array $s, array $datos) use ($armarAgregar, $armarCambiar, $armarQuitar, $armarCopia, $impErr) {
	$ops = array('agregar' => $armarAgregar, 'cambiar' => $armarCambiar, 'quitar' => $armarQuitar, 'copia_local' => $armarCopia);
	$op = isset($datos['operacion']) && is_string($datos['operacion']) ? $datos['operacion'] : '';
	if (!isset($ops[$op])) { return $impErr('¿Agregar, cambiar o quitar una impresora, o la copia en la impresora local?'); }
	return $ops[$op]($bd, $s, $datos);
};

// IP o ruta escrita en la tarjeta: sin espacios ni < > " ' ` (la pantalla la pinta como HTML), maximo 50
$impIp = function (array $extra): string {
	$ip = isset($extra['ip']) ? trim((string)$extra['ip']) : '';
	if (!preg_match('/^[\x21-\x7E]{1,50}$/', $ip) || preg_match('/[<>"\'`]/', $ip)) {
		throw new AsisError('Escribe la IP o ruta de la impresora (sin espacios, máximo 50 caracteres).');
	}
	return $ip;
};

return array(
	'nombre' => 'impresoras',
	'descripcion' => 'Zonas de despacho (impresoras) del local, Configuraciones > DESPACHO E IMPRESORAS. '
		. 'operacion "agregar": pide el nombre de la zona (COCINA, BARRA...); minutos para despachar (0 a 60), copias (0 a 5), '
		. 'tamaño de letra (0 a 3), margen izquierdo (0 a 80) y papel (80mm o 58mm) son opcionales. '
		. 'operacion "cambiar": id de listar_impresoras y solo lo que cambia; cambiar_ip = true si cambia la IP. '
		. 'operacion "quitar": id de listar_impresoras; si todavía se usa no se puede: ofrece pasar eso a otra impresora con asignar_impresora. '
		. 'operacion "copia_local": si = true o false, imprimir una copia del pedido en la impresora local de cada computadora. '
		. 'NUNCA pidas ni escribas la IP: la persona la escribe al confirmar. No maneja las impresoras locales ni el Test Impresion.',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'operacion' => array('type' => 'string', 'enum' => array('agregar', 'cambiar', 'quitar', 'copia_local')),
			'id' => array('type' => 'integer', 'description' => 'cambiar y quitar: de listar_impresoras'),
			'descripcion' => array('type' => 'string', 'description' => 'Nombre de la zona de despacho (máximo 50)'),
			'minutos' => array('type' => 'integer', 'description' => 'Minutos para despachar (0 a 60)'),
			'copias' => array('type' => 'integer', 'description' => 'Copias (0 a 5)'),
			'tamano_letra' => array('type' => 'integer', 'description' => 'Tamaño de letra (0 a 3)'),
			'margen_izquierda' => array('type' => 'integer', 'description' => 'Margen izquierdo (0 a 80)'),
			'papel' => array('type' => 'string', 'enum' => array_keys(ASIS_IMP_PAPEL)),
			'cambiar_ip' => array('type' => 'boolean', 'description' => 'cambiar: true si cambia la IP (se escribe al confirmar)'),
			'si' => array('type' => 'boolean', 'description' => 'copia_local: imprimir copia en la impresora local')
		),
		'required' => array('operacion')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'C1');
	},
	'consultas' => array(
		'listar_impresoras' => asisImpConsultaListar()
	),
	'validar' => function ($bd, array $s, array $datos) use ($armar) {
		$r = $armar($bd, $s, $datos);
		if (isset($r['errores'])) { return array('errores' => $r['errores']); }
		return array('datos' => $r['datos'], 'vista_previa' => $r['vista_previa']);
	},
	'ejecutar' => function ($bd, array $s, array $datos, array $extra) use ($armar, $impIp) {
		$r = $armar($bd, $s, $datos);
		if (isset($r['errores'])) { throw new AsisError($r['errores'][0]); }
		$p = $r['plan'];
		$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
		$fin = ' Recarga la página (F5) para que se aplique.';
		if ($datos['operacion'] === 'agregar') {
			$ip = $impIp($extra);
			$v = $p['valores'];
			// mismas columnas que ManejoBD_IUD tb=impresora + papel; img64 0, local 0, copia_local 0, estado 0
			asisQ($bd, 'INSERT INTO impresora (idorg, idsede, ip, descripcion, minutos_pedido, num_copias, var_size_font, var_margen_iz, img64, papel_size, local, copia_local, estado)
				VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, 0, 0, 0)',
				array($o, $sd, $ip, $p['descripcion'], $v['minutos_pedido'], $v['num_copias'], $v['var_size_font'], $v['var_margen_iz'], $v['papel_size']));
			return array('texto' => "Listo. Se agregó la impresora {$p['descripcion']}." . $fin, 'refrescar' => 'sistema');
		}
		if ($datos['operacion'] === 'cambiar') {
			$cambios = $p['cambios'];
			if ($p['ip']) { $cambios['ip'] = $impIp($extra); }
			// columnas de la lista fija ($impNum, papel_size, descripcion, ip), nunca de la IA
			$set = implode(', ', array_map(function ($col) { return "$col = ?"; }, array_keys($cambios)));
			asisQ($bd, "UPDATE impresora SET $set WHERE idimpresora = ? AND idorg = ? AND idsede = ? AND local = 0 AND estado = 0",
				array_merge(array_values($cambios), array($p['id'], $o, $sd)));
			return array('texto' => 'Listo. Se cambió la impresora.' . $fin, 'refrescar' => 'sistema');
		}
		if ($datos['operacion'] === 'quitar') {
			asisQ($bd, 'UPDATE impresora SET estado = 1 WHERE idimpresora = ? AND idorg = ? AND idsede = ? AND local = 0 AND estado = 0', array($p['id'], $o, $sd));
			return array('texto' => "Listo. Se quitó la impresora {$p['descripcion']}." . $fin, 'refrescar' => 'sistema');
		}
		asisQ($bd, 'UPDATE impresora SET copia_local = ? WHERE idorg = ? AND idsede = ? AND local = 1 AND estado = 0', array($p['valor'], $o, $sd));
		return array('texto' => 'Listo. ' . ($p['valor'] === 1 ? 'Se imprimirá' : 'Ya no se imprimirá') . ' una copia en la impresora local.' . $fin, 'refrescar' => 'sistema');
	}
);
