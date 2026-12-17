<?php
// Asistente IA - accion crear_usuario: crea un usuario del POS igual que "Nuevo usuario" de app/page/x-usuarios.html
// (tipoUsuario + xGuardarUs -> ManejoBD_IUD.php?tb=usuario). Contrato: plan del asistente, "Contrato de una accion".
// La clave NO pasa por la IA ni por asistente_accion: llega en $extra['clave'] desde la vista previa.

require_once __DIR__ . '/../_accesos.php';

// cargo => rol y codigos (tipoUsuario de x-usuarios.html). Administrador = todas las casillas; Colaborador = las que pida.
$cargos = array(
	'Mozo'          => array('rol' => 2, 'codigos' => array('A2')),
	'Cajero'        => array('rol' => 4, 'codigos' => array('A2', 'A3', 'A4', 'A5', 'A7', 'A8', 'A10', 'A11', 'A12', 'A28', 'A29')),
	'Administrador' => array('rol' => 1, 'codigos' => array_keys(ASIS_USUARIO_ACCESOS)),
	'Colaborador'   => array('rol' => 0, 'codigos' => null)
);

$codigoLista = 'asisAccesoCodigo';

// Valida y arma todo. Devuelve {errores} o {datos (mismo formato de entrada, sin clave), fila (para el INSERT), vista_previa}.
$armar = function ($bd, array $s, array $datos) use ($cargos, $codigoLista) {
	$err = function ($m) { return array('errores' => array($m)); };

	$txt = function ($k) use ($datos) { return isset($datos[$k]) && is_string($datos[$k]) ? $datos[$k] : ''; };
	$nombres = trim(preg_replace('/\s+/u', ' ', $txt('nombres')));
	if ($nombres === '') { return $err('Falta el nombre de la persona.'); }
	if (mb_strlen($nombres, 'UTF-8') > 100) { return $err('El nombre es muy largo (máximo 100 letras).'); }
	$nombres = mb_strtoupper($nombres, 'UTF-8');

	$cargo = null;
	foreach (array_keys($cargos) as $k) {
		if (isset($datos['cargo']) && is_string($datos['cargo']) && strtolower(trim($datos['cargo'])) === strtolower($k)) { $cargo = $k; }
	}
	if ($cargo === null) { return $err('El cargo debe ser Mozo, Cajero, Administrador o Colaborador.'); }
	if ($cargo === 'Administrador' && (int)$s['rol'] !== 1) { return $err('Solo un administrador puede crear otro administrador.'); }

	$usuario = trim($txt('usuario'));
	// sin usuario: se arma con el primer nombre (PEDRO PEREZ -> PEDRO); si ya existe se le suma un numero (abajo)
	$auto = $usuario === '';
	if ($auto) {
		$primero = explode(' ', $nombres)[0];
		$usuario = substr(preg_replace('/[^A-Z0-9]/', '', strtr($primero, array('Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N'))), 0, 13);
		if (strlen($usuario) < 2) { return $err('Dime con qué usuario entrará (2 a 15 letras o números).'); }
	}
	if (!preg_match('/^[A-Za-z0-9._]{2,15}$/', $usuario)) {
		return $err('El usuario solo puede tener letras, números, punto o guion bajo, de 2 a 15 caracteres.');
	}
	asisQ($bd, 'SELECT sufijo FROM sede WHERE idsede = ? AND idorg = ?', array((int)$s['idsede'], (int)$s['idorg']));
	$sede = $bd->fetchAll();
	if (!$sede) { return $err('No encontré tu local. Vuelve a entrar al sistema.'); }
	$sufijo = strtoupper(trim((string)$sede[0]['sufijo']));
	$login = $sufijo . strtoupper($usuario);
	if (strlen($login) > 20) { return $err("El usuario es muy largo: con el prefijo $sufijo pasa de 20 caracteres."); }

	$telefono = trim($txt('telefono'));
	if (strlen($telefono) > 50) { return $err('El teléfono es muy largo.'); }

	// codigos pedidos (preset del cargo o los del colaborador), en el orden de la pantalla
	$accesos = array();
	if ($cargo === 'Colaborador') {
		$pedidos = isset($datos['accesos']) && is_array($datos['accesos']) ? $datos['accesos'] : array();
		$marcados = array();
		foreach ($pedidos as $p) {
			$cod = is_string($p) ? $codigoLista($p) : null;
			if ($cod === null) { return $err('No conozco el acceso ' . (is_string($p) ? strtoupper(str_replace(',', '', trim($p))) : '?') . '.'); }
			$marcados[$cod] = true;
		}
		if (!$marcados) { return $err('Dime qué accesos tendrá el colaborador.'); }
		$codigos = array_values(array_filter(array_keys(ASIS_USUARIO_ACCESOS), function ($c) use ($marcados) { return isset($marcados[$c]); }));
		$accesos = $codigos;
	} else {
		$codigos = $cargos[$cargo]['codigos'];
	}

	// techo: quien no es administrador solo puede dar lo que el mismo tiene
	$avisos = array();
	if ((int)$s['rol'] !== 1) {
		$propios = (string)$s['acc'] . ',' . (isset($s['per']) ? (string)$s['per'] : '');
		$quedan = array(); $quitados = array();
		foreach ($codigos as $cod) {
			if (asisTieneAcc($propios, $cod)) { $quedan[] = $cod; } else { $quitados[] = $cod; }
		}
		if (!$quedan) { return $err('No puedo crearlo: no tienes ninguno de los accesos que necesita (' . implode(', ', $quitados) . ').'); }
		if ($quitados) { $avisos[] = 'No se incluyó: ' . implode(', ', $quitados) . ' (tú no los tienes)'; }
		$codigos = $quedan;
	}

	$acc = ''; $per = ''; $nombresAcc = array();
	foreach ($codigos as $cod) {
		if (strpos($cod, 'Pe') === 0) { $per .= $cod . ','; } else { $acc .= $cod . ','; }
		$nombresAcc[] = ASIS_USUARIO_ACCESOS[$cod];
	}

	// el login es global (log.php no filtra por sede): igual que alli, solo cuentan los activos (estado = 0)
	asisQ($bd, 'SELECT 1 FROM usuario WHERE UPPER(usuario) = ? AND estado = 0 LIMIT 1', array($login));
	if ($bd->fetchAll()) {
		if (!$auto) { return $err("Ya existe el usuario $login. Elige otro."); }
		// ponytail: busca el primer numero libre (PEDRO2..PEDRO99); 98 consultas como mucho
		$base = $usuario; $usuario = null;
		for ($n = 2; $n < 100 && $usuario === null; $n++) {
			$prueba = $sufijo . $base . $n;
			if (strlen($prueba) > 20) { break; }
			asisQ($bd, 'SELECT 1 FROM usuario WHERE UPPER(usuario) = ? AND estado = 0 LIMIT 1', array($prueba));
			if (!$bd->fetchAll()) { $usuario = $base . $n; $login = $prueba; }
		}
		if ($usuario === null) { return $err("Ya existe el usuario $login. Dime otro usuario para entrar."); }
	}

	// todos los accesos a la vista (la persona confirma lo que ve); Administrador = todas las casillas
	$resumen = $cargo === 'Administrador' ? 'Todos' : count($nombresAcc) . ': ' . implode(', ', $nombresAcc);
	$filas = array(array('Nombre', $nombres), array('Cargo', $cargo), array('Entra con', $login), array('Accesos', $resumen));
	if ($telefono !== '') { $filas[] = array('Teléfono', $telefono); }

	$norm = array('nombres' => $nombres, 'cargo' => $cargo, 'usuario' => $usuario);
	if ($cargo === 'Colaborador') { $norm['accesos'] = $accesos; }
	if ($telefono !== '') { $norm['telefono'] = $telefono; }

	return array(
		'datos' => $norm,
		'fila' => array(
			'nombres' => $nombres, 'cargo' => strtoupper($cargo), 'usuario' => $login, 'acc' => $acc, 'per' => $per,
			'rol' => $cargos[$cargo]['rol'], 'estadistica' => asisTieneAcc($acc, 'C5') ? 1 : 0, 'telefono' => $telefono
		),
		'vista_previa' => array(
			'titulo' => 'Crear usuario',
			'filas' => $filas,
			'avisos' => $avisos,
			'campos' => array('clave' => array('tipo' => 'password', 'etiqueta' => 'Clave (4 a 20 letras o números)'))
		)
	);
};

$validar = function ($bd, array $s, array $datos) use ($armar) {
	$r = $armar($bd, $s, $datos);
	if (isset($r['errores'])) { return array('errores' => $r['errores']); }
	return array('datos' => $r['datos'], 'vista_previa' => $r['vista_previa']);
};

$listaIa = array();
foreach (ASIS_USUARIO_ACCESOS as $cod => $nom) { $listaIa[] = "$cod=$nom"; }

return array(
	'nombre' => 'crear_usuario',
	'descripcion' => 'Crea un usuario para entrar al sistema en este local. Pide en este orden: nombre de la persona, '
		. 'cargo (Mozo, Cajero, Administrador o Colaborador). El usuario para entrar es opcional: si no lo dan, NO lo '
		. 'pidas, déjalo vacío y el sistema lo arma con el primer nombre (la persona lo ve antes de confirmar). Si lo dan, '
		. 'va sin el prefijo del local. Mozo, Cajero y Administrador ya traen sus accesos. Solo si es '
		. 'Colaborador pregunta qué podrá hacer y manda los códigos en "accesos". El teléfono es opcional. '
		. 'NUNCA pidas la clave: la persona la escribe al confirmar. '
		. 'Códigos de acceso: ' . implode('; ', $listaIa) . '.',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'nombres' => array('type' => 'string', 'description' => 'Nombre y apellido de la persona'),
			'cargo' => array('type' => 'string', 'enum' => array_keys($cargos)),
			'usuario' => array('type' => 'string', 'description' => 'Opcional. Usuario para entrar, sin el prefijo del local. Solo letras, números, punto o guion bajo; 2 a 15 caracteres. Vacío = se arma con el primer nombre'),
			'accesos' => array('type' => 'array', 'items' => array('type' => 'string', 'enum' => array_keys(ASIS_USUARIO_ACCESOS)),
				'description' => 'Solo para Colaborador: códigos de lo que podrá hacer'),
			'telefono' => array('type' => 'string', 'description' => 'Opcional')
		),
		'required' => array('nombres', 'cargo')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'C2');
	},
	'consultas' => array(),
	'validar' => $validar,
	'ejecutar' => function ($bd, array $s, array $datos, array $extra) use ($armar) {
		$r = $armar($bd, $s, $datos);
		if (isset($r['errores'])) { throw new AsisError($r['errores'][0]); }
		// clave obligatoria como en la pantalla (sin 123456 por defecto: un admin con clave conocida es un riesgo).
		// Solo ASCII visible: una tilde o emoji se guardaria distinto (pass es latin1) y no podria entrar. Sin trim.
		$clave = isset($extra['clave']) ? (string)$extra['clave'] : '';
		if (!preg_match('/^[\x21-\x7E]{4,20}$/', $clave)) {
			throw new AsisError('Escribe una clave de 4 a 20 letras o números, sin espacios ni tildes.');
		}
		$u = $r['fila'];
		// dos confirmaciones casi a la vez con el mismo login: usuario no tiene indice unico. El candado dura hasta el
		// fin de la peticion (despues del commit del endpoint) y se vuelve a revisar el login ya con el candado.
		$candado = 'asis_login_' . md5($u['usuario']);
		asisQ($bd, 'SELECT GET_LOCK(?, 5)', array($candado));
		if ((int)$bd->fetchColumn() !== 1) { throw new AsisError('Intenta de nuevo en un momento.'); }
		register_shutdown_function(function () use ($bd, $candado) {
			try { asisQ($bd, 'SELECT RELEASE_LOCK(?)', array($candado)); $bd->fetchColumn(); }
			catch (Throwable $e) { error_log('asistente crear_usuario: no se solto ' . $candado . ': ' . $e->getMessage()); }
		});
		// lectura con bloqueo: la de armar usa la foto de la transaccion, que no ve el commit de la otra peticion
		asisQ($bd, 'SELECT 1 FROM usuario WHERE UPPER(usuario) = ? AND estado = 0 LIMIT 1 LOCK IN SHARE MODE', array($u['usuario']));
		if ($bd->fetchAll()) { throw new AsisError("Ya existe el usuario {$u['usuario']}. Elige otro."); }
		// mismos valores que la pantalla: estado 0 activo, nuevo 0 (pide cambiar la clave), idalmacen 0 (ninguno)
		asisQ($bd, 'INSERT INTO usuario (idorg, idsede, nombres, cargo, usuario, pass, acc, per, estado, rol, nuevo, idalmacen, estadistica, telefono)
			VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, 0, 0, ?, ?)',
			array((int)$s['idorg'], (int)$s['idsede'], $u['nombres'], $u['cargo'], $u['usuario'], $clave, $u['acc'], $u['per'],
				$u['rol'], $u['estadistica'], $u['telefono']));
		return array('texto' => "Listo. {$u['nombres']} ya puede entrar con {$u['usuario']}.", 'refrescar' => 'usuarios');
	}
);
