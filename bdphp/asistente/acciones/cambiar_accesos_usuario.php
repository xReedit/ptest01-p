<?php
// Asistente IA - accion cambiar_accesos_usuario: da o quita accesos a un usuario del local, como "Editar" >
// "Elegir accesos uno por uno" > "Guardar usuario" de app/page/x-usuarios.html (xGuardarUs: acc/per en el orden de
// la pantalla, estadistica = tiene C5). No toca rol, cargo ni clave. Contrato: plan del asistente, "Contrato de una accion".

require_once __DIR__ . '/../_accesos.php';

// 'A1,A7,Pe1,' -> ['A1' => true, ...] (codigos tal cual, sin vacios)
$asisCodigos = function (string $t): array {
	$r = array();
	foreach (explode(',', $t) as $c) { $c = trim($c); if ($c !== '') { $r[$c] = true; } }
	return $r;
};

// lista de la IA -> codigos de la lista; {error} si alguno no existe
$asisPedidos = function ($v) {
	$r = array();
	foreach (is_array($v) ? $v : array() as $p) {
		$cod = is_string($p) ? asisAccesoCodigo($p) : null;
		if ($cod === null) { return array('error' => 'No conozco el acceso ' . (is_string($p) ? strtoupper(trim($p)) : '?') . '.'); }
		$r[$cod] = true;
	}
	return array('codigos' => $r);
};

$armar = function ($bd, array $s, array $datos) use ($asisCodigos, $asisPedidos) {
	$err = function ($m) { return array('errores' => array($m)); };

	$id = isset($datos['idusuario']) && (is_int($datos['idusuario']) || ctype_digit((string)$datos['idusuario'])) ? (int)$datos['idusuario'] : 0;
	asisQ($bd, 'SELECT idusuario, nombres, usuario, rol, acc, per FROM usuario WHERE idusuario = ? AND idorg = ? AND idsede = ? AND estado = 0',
		array($id, (int)$s['idorg'], (int)$s['idsede']));
	$u = $bd->fetchAll();
	if (!$u) { return $err('No encontré ese usuario en tu local. Usa buscar_usuario.'); }
	$u = $u[0];
	if ((int)$u['idusuario'] === (int)$s['idusuario']) { return $err('No puedes cambiar tus propios accesos. Pídeselo a otro administrador.'); }
	if ((int)$u['rol'] === 3) { return $err('Es repartidor: entra a la app de delivery y no usa accesos del sistema.'); }
	if ((int)$u['rol'] === 1 && (int)$s['rol'] !== 1) { return $err('Solo un administrador puede cambiar los accesos de otro administrador.'); }

	$ag = $asisPedidos(isset($datos['agregar']) ? $datos['agregar'] : array());
	if (isset($ag['error'])) { return $err($ag['error']); }
	$qu = $asisPedidos(isset($datos['quitar']) ? $datos['quitar'] : array());
	if (isset($qu['error'])) { return $err($qu['error']); }
	$ag = $ag['codigos']; $qu = $qu['codigos'];
	if (!$ag && !$qu) { return $err('Dime qué accesos le doy o le quito.'); }
	foreach ($ag as $c => $_) { if (isset($qu[$c])) { return $err('No puedo dar y quitar el mismo acceso (' . ASIS_USUARIO_ACCESOS[$c] . ').'); } }

	// techo: quien no es administrador solo puede dar lo que el mismo tiene
	if ((int)$s['rol'] !== 1) {
		$propios = (string)$s['acc'] . ',' . (isset($s['per']) ? (string)$s['per'] : '');
		foreach ($ag as $c => $_) {
			if (!asisTieneAcc($propios, $c)) { return $err('No puedes dar ' . ASIS_USUARIO_ACCESOS[$c] . ': tú no lo tienes.'); }
		}
	}

	$antes = $asisCodigos((string)$u['acc'] . ',' . (string)$u['per']);
	$avisos = array(); $agregados = array(); $quitados = array();
	foreach (ASIS_USUARIO_ACCESOS as $c => $nom) { // en el orden de la pantalla
		if (isset($ag[$c])) { if (isset($antes[$c])) { $avisos[] = "Ya tenía $nom."; } else { $agregados[] = $nom; } }
		if (isset($qu[$c])) { if (!isset($antes[$c])) { $avisos[] = "No tenía $nom."; } else { $quitados[] = $nom; } }
	}
	if (!$agregados && !$quitados) { return $err('No hay nada que cambiar: ' . implode(' ', $avisos)); }

	// resultado en el orden de la pantalla; codigos que la pantalla ya no muestra se conservan al final
	$final = array_diff_key($antes + $ag, $qu);
	$acc = ''; $per = '';
	foreach (array_keys(ASIS_USUARIO_ACCESOS) as $c) {
		if (!isset($final[$c])) { continue; }
		if (strpos($c, 'Pe') === 0) { $per .= $c . ','; } else { $acc .= $c . ','; }
		unset($final[$c]);
	}
	foreach (array_keys($final) as $c) { if (strpos($c, 'Pe') === 0) { $per .= $c . ','; } else { $acc .= $c . ','; } }

	$filas = array(array('Usuario', $u['nombres'] . ' (' . $u['usuario'] . ')'));
	if ($agregados) { $filas[] = array('Le doy', implode(', ', $agregados)); }
	if ($quitados) { $filas[] = array('Le quito', implode(', ', $quitados)); }

	$norm = array('idusuario' => (int)$u['idusuario']);
	if ($ag) { $norm['agregar'] = array_keys($ag); }
	if ($qu) { $norm['quitar'] = array_keys($qu); }
	return array(
		'datos' => $norm,
		'fila' => array('idusuario' => (int)$u['idusuario'], 'nombres' => $u['nombres'], 'acc' => $acc, 'per' => $per,
			'estadistica' => asisTieneAcc($acc, 'C5') ? 1 : 0),
		'vista_previa' => array('titulo' => 'Cambiar accesos', 'filas' => $filas, 'avisos' => $avisos, 'campos' => (object)array())
	);
};

$listaIa = array();
foreach (ASIS_USUARIO_ACCESOS as $cod => $nom) { $listaIa[] = "$cod=$nom"; }

return array(
	'nombre' => 'cambiar_accesos_usuario',
	'descripcion' => 'Da o quita accesos (pantallas y permisos) a un usuario de este local. Busca a la persona con '
		. 'buscar_usuario; si hay varias con ese nombre, pregunta cuál. Manda en "agregar" y "quitar" los códigos. '
		. 'No cambia rol ni clave. Códigos de acceso: ' . implode('; ', $listaIa) . '.',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'idusuario' => array('type' => 'integer', 'description' => 'De buscar_usuario'),
			'agregar' => array('type' => 'array', 'items' => array('type' => 'string', 'enum' => array_keys(ASIS_USUARIO_ACCESOS)),
				'description' => 'Códigos de accesos que se le dan'),
			'quitar' => array('type' => 'array', 'items' => array('type' => 'string', 'enum' => array_keys(ASIS_USUARIO_ACCESOS)),
				'description' => 'Códigos de accesos que se le quitan')
		),
		'required' => array('idusuario')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'C2');
	},
	'consultas' => array(
		'buscar_usuario' => array(
			'descripcion' => 'Busca usuarios de este local por nombre o usuario (máximo 10). Dice su cargo y qué accesos tiene.',
			'esquema' => array('type' => 'object', 'properties' => array('texto' => array('type' => 'string')), 'required' => array('texto')),
			'fn' => function ($bd, array $s, array $args) use ($asisCodigos) {
				$t = trim((string)(isset($args['texto']) && is_string($args['texto']) ? $args['texto'] : ''));
				if ($t === '') { return array(); }
				$like = '%' . addcslashes(mb_substr($t, 0, 60, 'UTF-8'), '%_\\') . '%';
				asisQ($bd, 'SELECT idusuario, nombres, usuario, cargo, acc, per FROM usuario
					WHERE idorg = ? AND idsede = ? AND estado = 0 AND (nombres LIKE ? OR usuario LIKE ?) ORDER BY nombres LIMIT 10',
					array((int)$s['idorg'], (int)$s['idsede'], $like, $like));
				$r = array();
				foreach ($bd->fetchAll() as $f) {
					$tiene = array();
					foreach (array_keys($asisCodigos((string)$f['acc'] . ',' . (string)$f['per'])) as $c) {
						if (isset(ASIS_USUARIO_ACCESOS[$c])) { $tiene[] = $c; }
					}
					$r[] = array('idusuario' => (int)$f['idusuario'], 'nombres' => $f['nombres'], 'usuario' => $f['usuario'],
						'cargo' => $f['cargo'], 'accesos' => $tiene);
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
		$f = $r['fila'];
		asisQ($bd, 'UPDATE usuario SET acc = ?, per = ?, estadistica = ? WHERE idusuario = ? AND idorg = ? AND idsede = ? AND estado = 0',
			array($f['acc'], $f['per'], $f['estadistica'], $f['idusuario'], (int)$s['idorg'], (int)$s['idsede']));
		return array('texto' => "Listo. Cambié los accesos de {$f['nombres']}.", 'refrescar' => 'usuarios');
	}
);
