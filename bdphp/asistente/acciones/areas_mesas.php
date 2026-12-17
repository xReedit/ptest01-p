<?php
// Asistente IA - accion areas_mesas: areas de mesas del local (Configuraciones > AREAS Y MESAS) y el boton
// Prender/Apagar de PLANO DEL SALON. Contrato: plan del asistente, "Contrato de una accion".
// La pantalla (log_009.php op 50/51) borra TODAS las areas y las vuelve a insertar (cambian los ids). Aqui NO: cada
// operacion toca UNA fila en su lugar y conserva su id (las reglas de impresora siguen pegadas al id).
// Modo de la sede (sede.mesas_alfanumerica '1' = alfanumerica con prefijo): se trabaja solo con las areas activas de
// ese modo, igual que el filtro de op 5001. Cambiar de modo, en pantalla.
// Plano 3D (log_maqueta.php): plano_area.area = titulo sin espacios (REPLACE(titulo, ' ', '') de op 5001).
// Pedido abierto en una mesa = lo que Control de mesas pinta ocupado (procedure_refresh_mesas_501):
// pedido.idsede, nummesa y (estado = 0 o confirmar_pago = 1). Mesa alfanumerica = prefijo + numero de 2 cifras.
// ponytail: pedidos abiertos de los ultimos 15 dias por idx_idsede_fecha_hora (como log_maqueta op=platos).

$amModoAlfa = function ($bd, array $s) {
	asisQ($bd, 'SELECT mesas_alfanumerica FROM sede WHERE idsede = ? AND idorg = ?', array((int)$s['idsede'], (int)$s['idorg']));
	return (string)$bd->fetchColumn() === '1';
};

// areas activas del modo actual
$amAreas = function ($bd, array $s, bool $alfa) {
	$filtro = $alfa ? "tipo_mesa = 'alfanumerica'" : "(tipo_mesa IS NULL OR tipo_mesa = '' OR tipo_mesa = 'numerica')";
	asisQ($bd, "SELECT idarea_mesa AS id, titulo, num_mesa_ini AS desde, num_mesa_fin AS hasta, prefijo_mesa AS prefijo, reglas_impresora
		FROM area_mesa WHERE idsede = ? AND idorg = ? AND estado = '0' AND $filtro ORDER BY prefijo_mesa, num_mesa_ini, idarea_mesa",
		array((int)$s['idsede'], (int)$s['idorg']));
	return array_map(function ($f) use ($alfa) {
		return array('id' => (int)$f['id'], 'titulo' => trim($f['titulo']), 'desde' => (int)$f['desde'], 'hasta' => (int)$f['hasta'],
			'prefijo' => $alfa ? trim((string)$f['prefijo']) : '', 'reglas' => trim((string)$f['reglas_impresora']) !== '');
	}, $bd->fetchAll());
};

// claves de plano_area de la sede => true
$amPlanos = function ($bd, array $s) {
	asisQ($bd, 'SELECT area FROM plano_area WHERE idsede = ?', array((int)$s['idsede']));
	$r = array();
	foreach ($bd->fetchAll() as $f) { $r[(string)$f['area']] = true; }
	return $r;
};

$amClave = function ($titulo) { return str_replace(' ', '', $titulo); };

// codigos de mesa del area, como x-control-mesas.html (prefijo + xCeroIzq(i, 2)); en mayusculas para comparar
$amMesas = function (array $a) {
	$r = array();
	for ($i = $a['desde']; $i <= $a['hasta']; $i++) { $r[] = $a['prefijo'] === '' ? (string)$i : strtoupper($a['prefijo']) . str_pad((string)$i, 2, '0', STR_PAD_LEFT); }
	return $r;
};

$amTexto = function (array $a) {
	return $a['prefijo'] === '' ? "{$a['desde']} a {$a['hasta']}"
		: $a['prefijo'] . str_pad((string)$a['desde'], 2, '0', STR_PAD_LEFT) . ' a ' . $a['prefijo'] . str_pad((string)$a['hasta'], 2, '0', STR_PAD_LEFT);
};

// primera mesa de $codigos con pedido abierto, o null
$amAbierta = function ($bd, array $s, bool $alfa, array $codigos) {
	if (!$codigos) { return null; }
	$marcas = implode(',', array_fill(0, count($codigos), '?'));
	// numerica: el trigger trg_pedido_normalizar_mesa_bi quita ceros, pero los pedidos viejos pueden tener "05"
	$cond = $alfa ? "p.nummesa IN ($marcas)" : "p.nummesa REGEXP '^[0-9]+$' AND CAST(p.nummesa AS UNSIGNED) IN ($marcas)";
	asisQ($bd, "SELECT p.nummesa FROM pedido p FORCE INDEX (idx_idsede_fecha_hora)
		WHERE p.idsede = ? AND p.fecha_hora >= NOW() - INTERVAL 15 DAY AND (p.estado = 0 OR p.confirmar_pago = 1) AND $cond
		ORDER BY p.idpedido LIMIT 1", array_merge(array((int)$s['idsede']), $codigos));
	$m = $bd->fetchColumn();
	return $m === null ? null : trim((string)$m);
};

$amEntero = function ($v) {
	$n = asisNum($v);
	return ($n === null || $n != floor($n) || $n < 1 || $n > 127) ? null : (int)$n;
};

// agregar y cambiar: $base = area actual (cambiar) o null (agregar). Devuelve {errores} o el area nueva.
$amArea = function (array $datos, $base, bool $alfa, array $areas) use ($amEntero, $amClave, $amTexto) {
	$err = function ($m) { return array('errores' => array($m)); };
	$v = function ($k) use ($datos) { return array_key_exists($k, $datos) && $datos[$k] !== null && $datos[$k] !== ''; };
	$n = $base === null ? array('titulo' => '', 'desde' => 0, 'hasta' => 0, 'prefijo' => '') : $base;
	// lo que no viene se queda como esta (un area vieja con un nombre raro igual se puede cambiar de rango)
	if ($v('titulo')) {
		$n['titulo'] = is_string($datos['titulo']) ? mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $datos['titulo'])), 'UTF-8') : '';
		if (mb_strlen($n['titulo'], 'UTF-8') > 30) { return $err('El nombre del área es muy largo (máximo 30 letras).'); }
		if (preg_match('/[\x00-\x1f\x7f<>"\'&\\\\`]/u', $n['titulo'])) { return $err('El nombre del área no puede llevar comillas ni los signos < > & \\ `.'); }
	}
	if ($n['titulo'] === '') { return $err('Falta el nombre del área, por ejemplo TERRAZA.'); }
	foreach (array('desde', 'hasta') as $k) {
		if (!$v($k)) { continue; }
		$e = $amEntero($datos[$k]);
		if ($e === null) { return $err('Los números de mesa van de 1 a 127.'); }
		$n[$k] = $e;
	}
	if ($n['desde'] === 0 || $n['hasta'] === 0) { return $err('¿De qué mesa a qué mesa? Por ejemplo de la 1 a la 10.'); }
	if ($n['desde'] > $n['hasta']) { return $err('La mesa "desde" no puede ser mayor que la mesa "hasta".'); }
	if ($v('prefijo')) {
		if (!$alfa) { return $err('Tu local usa mesas con número: el prefijo no aplica.'); }
		$n['prefijo'] = is_string($datos['prefijo']) ? trim($datos['prefijo']) : '';
		if (strlen($n['prefijo']) > 10 || preg_match('/[\x00-\x1f\x7f<>"\'&\\\\`]/u', $n['prefijo'])) { return $err('El prefijo tiene máximo 10 letras, sin comillas ni signos raros.'); }
	}
	if ($alfa && $n['prefijo'] === '') { return $err('Falta el prefijo de las mesas, por ejemplo S1-.'); }
	foreach ($areas as $a) {
		if ($base !== null && $a['id'] === $base['id']) { continue; }
		if (mb_strtoupper($amClave($a['titulo']), 'UTF-8') === $amClave($n['titulo'])) { return $err("Ya hay un área llamada {$a['titulo']}."); }
		if (strtoupper($a['prefijo']) === strtoupper($n['prefijo']) && $n['desde'] <= $a['hasta'] && $a['desde'] <= $n['hasta']) {
			return $err('Las mesas ' . $amTexto($n) . " se cruzan con el área {$a['titulo']} (mesas " . $amTexto($a) . ').');
		}
	}
	return $n;
};

$armar = function ($bd, array $s, array $datos)
	use ($amModoAlfa, $amAreas, $amPlanos, $amClave, $amMesas, $amTexto, $amAbierta, $amArea) {
	$err = function ($m) { return array('errores' => array($m)); };
	$vp = function ($titulo, $filas, $avisos) { return array('titulo' => $titulo, 'filas' => $filas, 'avisos' => $avisos, 'campos' => (object)array()); };
	$op = isset($datos['operacion']) && is_string($datos['operacion']) ? $datos['operacion'] : '';
	if (!in_array($op, array('agregar', 'cambiar', 'quitar', 'vista_3d'), true)) { return $err('¿Agregar, cambiar o quitar un área, o prender o apagar la vista 3D?'); }
	$planos = $amPlanos($bd, $s);

	if ($op === 'vista_3d') { // copia de log_maqueta.php op=activar
		$a = isset($datos['activo']) ? $datos['activo'] : null;
		if (!is_bool($a)) { return $err('¿Prender o apagar la vista 3D?'); }
		asisQ($bd, 'SELECT maqueta_3d FROM sede_opciones WHERE idsede = ?', array((int)$s['idsede']));
		if (((string)$bd->fetchColumn() === '1') === $a) { return $err('Eso ya está así. No hay nada que cambiar.'); }
		if ($a && !$planos) { return $err('Primero diseña el plano en PLANO DEL SALÓN.'); }
		return array('datos' => array('operacion' => $op, 'activo' => $a), 'plan' => array(),
			'vista_previa' => $vp('Vista 3D del salón', array(array('Vista 3D en Control de pedidos', $a ? 'Apagada → Prendida' : 'Prendida → Apagada')), array()));
	}

	$alfa = $amModoAlfa($bd, $s);
	$areas = $amAreas($bd, $s, $alfa);
	$avisos = array();
	if ($op === 'agregar') {
		$n = $amArea($datos, null, $alfa, $areas);
		if (isset($n['errores'])) { return $n; }
		if (isset($planos[$amClave($n['titulo'])])) { $avisos[] = 'Usará el diseño del plano guardado con ese nombre.'; }
		if (!$areas && isset($planos[''])) { $avisos[] = 'El plano del salón que dibujaste sin áreas deja de mostrarse.'; }
		$norm = array('operacion' => $op, 'titulo' => $n['titulo'], 'desde' => $n['desde'], 'hasta' => $n['hasta']);
		if ($alfa) { $norm['prefijo'] = $n['prefijo']; }
		return array('datos' => $norm, 'plan' => array('alfa' => $alfa, 'area' => $n),
			'vista_previa' => $vp('Agregar área de mesas', array(array('Área', $n['titulo']), array('Mesas', $amTexto($n))), $avisos));
	}

	$id = isset($datos['idarea_mesa']) && (is_int($datos['idarea_mesa']) || (is_string($datos['idarea_mesa']) && ctype_digit($datos['idarea_mesa']))) ? (int)$datos['idarea_mesa'] : 0;
	$base = null;
	foreach ($areas as $a) { if ($a['id'] === $id) { $base = $a; } }
	if ($base === null) { return $err('No encontré esa área en tu local. Usa listar_areas_mesas.'); }
	$claveVieja = $amClave($base['titulo']);

	if ($op === 'quitar') {
		$m = $amAbierta($bd, $s, $alfa, $amMesas($base));
		if ($m !== null) { return $err("La mesa $m tiene un pedido abierto. Ciérralo primero."); }
		$avisos[] = 'Las mesas ' . $amTexto($base) . ' dejan de estar en un área.';
		if ($base['reglas']) { $avisos[] = 'Sus reglas de impresora se pierden.'; }
		if (isset($planos[$claveVieja])) { $avisos[] = 'El diseño del plano de esa área deja de mostrarse.'; }
		return array('datos' => array('operacion' => $op, 'idarea_mesa' => $id), 'plan' => array('id' => $id),
			'vista_previa' => $vp('Quitar área de mesas', array(array($base['titulo'], 'mesas ' . $amTexto($base) . ' → se quita')), $avisos));
	}

	// cambiar
	$n = $amArea($datos, $base, $alfa, $areas);
	if (isset($n['errores'])) { return $n; }
	$filas = array();
	if ($n['titulo'] !== $base['titulo']) { $filas[] = array('Nombre', "{$base['titulo']} → {$n['titulo']}"); }
	if ($amTexto($n) !== $amTexto($base)) { $filas[] = array('Mesas', $amTexto($base) . ' → ' . $amTexto($n)); }
	if (!$filas) { return $err('Eso ya está así. No hay nada que cambiar.'); }
	// mesas que salen del area: no pueden tener pedidos abiertos
	$m = $amAbierta($bd, $s, $alfa, array_values(array_diff($amMesas($base), $amMesas($n))));
	if ($m !== null) { return $err("La mesa $m tiene un pedido abierto. Ciérralo primero."); }
	$renombrar = null;
	$claveNueva = $amClave($n['titulo']);
	if ($claveNueva !== $claveVieja && isset($planos[$claveVieja])) {
		if (isset($planos[$claveNueva])) { $avisos[] = 'El diseño del plano de esa área se pierde: ya hay otro diseño guardado con el nombre nuevo y se usará ese.'; }
		else { $renombrar = array($claveVieja, $claveNueva); $avisos[] = 'El diseño del plano del salón se mantiene con el nombre nuevo.'; }
	}
	if ($amTexto($n) !== $amTexto($base) && (isset($planos[$claveVieja]) || isset($planos[$claveNueva]))) {
		$avisos[] = 'Revisa el PLANO DEL SALÓN: las mesas dibujadas pueden no coincidir con el rango nuevo.';
	}
	$norm = array('operacion' => $op, 'idarea_mesa' => $id, 'titulo' => $n['titulo'], 'desde' => $n['desde'], 'hasta' => $n['hasta']);
	if ($alfa) { $norm['prefijo'] = $n['prefijo']; }
	return array('datos' => $norm, 'plan' => array('alfa' => $alfa, 'id' => $id, 'area' => $n, 'renombrar' => $renombrar),
		'vista_previa' => $vp('Cambiar área de mesas', $filas, $avisos));
};

return array(
	'nombre' => 'areas_mesas',
	'descripcion' => 'Áreas de mesas del local (Configuraciones > AREAS Y MESAS) y la vista 3D del salón. '
		. 'Usa listar_areas_mesas antes: dice si el local usa mesas con número o alfanuméricas (con prefijo, como S1-01). '
		. 'operacion "agregar": titulo, desde y hasta (números de mesa de 1 a 127; los rangos de dos áreas no se pueden cruzar) y, solo si el local es alfanumérico, prefijo. '
		. 'operacion "cambiar": idarea_mesa y solo lo que cambia (titulo, desde, hasta, prefijo). '
		. 'operacion "quitar": idarea_mesa. No se puede quitar ni sacar mesas que tengan un pedido abierto. '
		. 'operacion "vista_3d": activo true o false prende o apaga la vista 3D en Control de pedidos (botón Prender/Apagar de PLANO DEL SALÓN). '
		. 'Diseñar el plano 3D y cambiar entre mesas con número y alfanuméricas se hacen en la pantalla, no aquí. '
		. 'La pestaña HOLDING se ve con soporte.',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'operacion' => array('type' => 'string', 'enum' => array('agregar', 'cambiar', 'quitar', 'vista_3d')),
			'idarea_mesa' => array('type' => 'integer', 'description' => 'cambiar y quitar: de listar_areas_mesas'),
			'titulo' => array('type' => 'string', 'description' => 'agregar y cambiar: nombre del área, máximo 30 letras'),
			'desde' => array('type' => 'integer', 'description' => 'agregar y cambiar: primera mesa (1 a 127)'),
			'hasta' => array('type' => 'integer', 'description' => 'agregar y cambiar: última mesa (1 a 127)'),
			'prefijo' => array('type' => 'string', 'description' => 'solo locales alfanuméricos: por ejemplo S1-'),
			'activo' => array('type' => 'boolean', 'description' => 'vista_3d: true prende, false apaga')
		),
		'required' => array('operacion')
	),
	// ponytail: log_maqueta op=activar tambien acepta C7 ("Diseña tu Salón 3D"); aqui la accion entera pide C1 o rol 1
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'C1');
	},
	'consultas' => array(
		'listar_areas_mesas' => array(
			'descripcion' => 'Áreas de mesas de este local (rango de mesas, prefijo, si tienen reglas de impresora y diseño 3D), el tipo de mesas del local y si la vista 3D está prendida.',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) use ($amModoAlfa, $amAreas, $amPlanos, $amClave) {
				$alfa = $amModoAlfa($bd, $s);
				$planos = $amPlanos($bd, $s);
				asisQ($bd, 'SELECT maqueta_3d FROM sede_opciones WHERE idsede = ?', array((int)$s['idsede']));
				$r = array('tipo_mesas' => $alfa ? 'alfanumericas' : 'con numero', 'vista_3d_prendida' => (string)$bd->fetchColumn() === '1', 'areas' => array());
				foreach ($amAreas($bd, $s, $alfa) as $a) {
					$x = array('idarea_mesa' => $a['id'], 'titulo' => $a['titulo'], 'desde' => $a['desde'], 'hasta' => $a['hasta']);
					if ($alfa) { $x['prefijo'] = $a['prefijo']; }
					$x['reglas_impresora'] = $a['reglas'];
					$x['diseno_3d'] = isset($planos[$amClave($a['titulo'])]);
					$r['areas'][] = $x;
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
	'ejecutar' => function ($bd, array $s, array $datos, array $extra) use ($armar) {
		$r = $armar($bd, $s, $datos);
		if (isset($r['errores'])) { throw new AsisError($r['errores'][0]); }
		$p = $r['plan']; $o = (int)$s['idorg']; $sd = (int)$s['idsede'];
		$fin = 'Recarga la página (F5) para que se aplique.';
		if ($datos['operacion'] === 'vista_3d') {
			if ($datos['activo']) {
				asisQ($bd, "INSERT INTO sede_opciones (idsede, hora_cierre_dia, maqueta_3d) VALUES (?, '00:00', '1') ON DUPLICATE KEY UPDATE maqueta_3d = '1'", array($sd));
			} else {
				asisQ($bd, "UPDATE sede_opciones SET maqueta_3d = '0' WHERE idsede = ?", array($sd));
			}
			return array('texto' => 'Listo. Vista 3D ' . ($datos['activo'] ? 'prendida' : 'apagada') . ". $fin", 'refrescar' => 'sistema');
		}
		if ($datos['operacion'] === 'quitar') {
			asisQ($bd, "UPDATE area_mesa SET estado = '1' WHERE idarea_mesa = ? AND idsede = ? AND idorg = ? AND estado = '0'", array($p['id'], $sd, $o));
			return array('texto' => "Listo. Área quitada. $fin", 'refrescar' => 'sistema');
		}
		$a = $p['area'];
		if ($datos['operacion'] === 'agregar') {
			asisQ($bd, "INSERT INTO area_mesa (idsede, idorg, titulo, descripcion, idimpresora_precuenta, num_mesa_ini, num_mesa_fin, estado, tipo_mesa, prefijo_mesa, reglas_impresora)
				VALUES (?, ?, ?, '', 0, ?, ?, '0', ?, ?, '')", array($sd, $o, $a['titulo'], $a['desde'], $a['hasta'], $p['alfa'] ? 'alfanumerica' : 'numerica', $a['prefijo']));
			return array('texto' => "Listo. Área {$a['titulo']} agregada. $fin", 'refrescar' => 'sistema');
		}
		asisQ($bd, "UPDATE area_mesa SET titulo = ?, num_mesa_ini = ?, num_mesa_fin = ?" . ($p['alfa'] ? ', prefijo_mesa = ?' : '')
			. " WHERE idarea_mesa = ? AND idsede = ? AND idorg = ? AND estado = '0'",
			array_merge(array($a['titulo'], $a['desde'], $a['hasta']), $p['alfa'] ? array($a['prefijo']) : array(), array($p['id'], $sd, $o)));
		if ($p['renombrar'] !== null) {
			asisQ($bd, 'UPDATE plano_area SET area = ? WHERE idsede = ? AND area = ?', array($p['renombrar'][1], $sd, $p['renombrar'][0]));
		}
		return array('texto' => "Listo. Área {$a['titulo']} cambiada. $fin", 'refrescar' => 'sistema');
	}
);
