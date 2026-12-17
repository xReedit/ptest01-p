<?php
// Asistente IA del POS: nucleo (config, sesion, permisos, topes, historial, acciones pendientes).
// Plan: docs/superpowers/plans/2026-11-30-asistente-ia-pos.md  -  Deploy: plan/ASISTENTE-IA-DEPLOY.md
// Tablas: asistente_sede, asistente_mensaje, asistente_accion (migracion 094).
// Todo SQL con prepare/execute; idorg/idsede/idusuario salen siempre de la sesion ($s = asisSesion()).

if (!class_exists('AsisError')) {
	// El mensaje es apto para mostrarlo al usuario tal cual (los errores tecnicos van a error_log).
	class AsisError extends Exception {}
}

define('ASIS_MSG_TOPE', 'Hoy ya se usó el asistente el máximo de veces. Vuelve mañana o llama a soporte.');
define('ASIS_MSG_TOPE_USUARIO', 'Hoy ya usaste el asistente el máximo de veces. Vuelve mañana o pídeselo a un administrador.');
define('ASIS_MSG_LLENO', 'El asistente está atendiendo a muchas personas ahora. Intenta en un minuto.');
define('ASIS_CUPOS_MAX', 50); // techo de ASISTENTE_MAX_SIMULTANEAS: PHP-FPM tiene 60 procesos en total
define('ASIS_ACCION_MINUTOS', 15); // una accion pendiente vence a los 15 min
// JSON que se GUARDA en asistente_*: escapado (\u00f1, \ud83c\udf55), sin JSON_UNESCAPED_UNICODE. Asi un emoji (4 bytes) no
// depende del charset de la conexion: en utf8 (3 bytes, la de xManejoBD) el JSON crudo se cortaba y json_decode daba null.
define('ASIS_JSON_BD', JSON_INVALID_UTF8_SUBSTITUTE);

// ---------------- config ----------------
// private/asistente_secrets.php (constantes); una variable de entorno con el mismo nombre tiene prioridad.
// NO usa la config de lectura de facturas (compras_secrets.php).
function asisConfig(): array {
	$f = __DIR__ . '/../../private/asistente_secrets.php';
	if (is_file($f)) { require_once $f; }
	$get = function ($k, $def) {
		$e = getenv($k);
		if ($e !== false && $e !== '') { return $e; }
		return defined($k) ? constant($k) : $def;
	};
	$entero = function ($k, $def) use ($get) {
		$v = (int)$get($k, $def);
		return $v > 0 ? $v : $def;
	};
	$c = array(
		'proveedor'     => strtolower(trim((string)$get('ASISTENTE_IA_PROVEEDOR', ''))),
		'modelo'        => trim((string)$get('ASISTENTE_IA_MODELO', '')),
		'clave'         => trim((string)$get('ASISTENTE_IA_API_KEY', '')),
		'limite_dia'    => $entero('ASISTENTE_LIMITE_DIA', 100),
		'limite_global' => $entero('ASISTENTE_LIMITE_GLOBAL_DIA', 3000),
		'limite_usuario' => $entero('ASISTENTE_LIMITE_USUARIO_DIA', 40),
		'tokens_global' => $entero('ASISTENTE_TOKENS_GLOBAL_DIA', 50000000),
		'simultaneas'   => min(ASIS_CUPOS_MAX, $entero('ASISTENTE_MAX_SIMULTANEAS', 10)),
		// total por mensaje (todas las vueltas). nginx corta a 60 s: techo 55
		'timeout'       => min(55, $entero('ASISTENTE_TIMEOUT', 45)),
		// solo openai: minimal | low | medium | high; '' = modelo sin razonamiento (no se manda)
		'razonamiento'  => strtolower(trim((string)$get('ASISTENTE_IA_RAZONAMIENTO', 'medium'))),
		'manual'        => __DIR__ . '/conocimiento/manual.md'
	);
	if (!in_array($c['razonamiento'], array('', 'minimal', 'low', 'medium', 'high'), true)) { $c['razonamiento'] = 'medium'; }
	if (!in_array($c['proveedor'], array('claude', 'openai'), true) || $c['modelo'] === '' || $c['clave'] === '' || strpos($c['clave'], 'PEGA_AQUI') !== false) {
		throw new AsisError('El asistente no está configurado.');
	}
	return $c;
}

// ---------------- sesion y permisos ----------------
function asisSesion(): array {
	$v = function ($k) { return isset($_SESSION[$k]) ? $_SESSION[$k] : null; };
	return array(
		'idorg'     => (int)$v('ido'),
		'idsede'    => (int)$v('idsede'),
		'idusuario' => (int)$v('idusuario'),
		'rol'       => (int)$v('rol'),
		'acc'       => (string)$v('acc'),
		'per'       => (string)$v('per')
	);
}

// Permisos de AHORA: rol/acc/per se leen de la BD (si un admin le quito accesos o lo dio de baja, vale desde ya).
// idorg/idsede quedan los de la sesion: un admin puede estar trabajando en otra sede (log.php op -1001).
function asisSesionFresca($bd, array $s): array {
	asisQ($bd, 'SELECT rol, acc, per, estado FROM usuario WHERE idusuario = ?', array((int)$s['idusuario']));
	$r = $bd->fetchAll();
	if (!$r || (int)$r[0]['estado'] !== 0) { throw new AsisError('Tu usuario no está activo. Vuelve a entrar al sistema.'); }
	$s['rol'] = (int)$r[0]['rol'];
	$s['acc'] = (string)$r[0]['acc'];
	$s['per'] = (string)$r[0]['per'];
	return $s;
}

// 'A1' no es 'A10': se compara el codigo completo entre comas
function asisTieneAcc(string $acc, string $codigo): bool {
	$acc = str_replace(' ', '', $acc);
	$codigo = str_replace(' ', '', $codigo);
	if ($codigo === '') { return false; }
	return strpos(',' . $acc . ',', ',' . $codigo . ',') !== false;
}

// nombre => definicion (contrato en docs/.../contrato-accion). acciones.php devuelve la lista de nombres;
// cada bdphp/asistente/acciones/<nombre>.php hace return array(...).
function asisAcciones(): array {
	static $cache = null;
	if ($cache !== null) { return $cache; }
	$cache = array();
	foreach ((array)(require __DIR__ . '/acciones.php') as $nombre) {
		if (!is_string($nombre) || !preg_match('/^[a-z0-9_]+$/', $nombre)) {
			throw new Exception("asistente: nombre de accion invalido en acciones.php: " . var_export($nombre, true));
		}
		$def = require __DIR__ . '/acciones/' . $nombre . '.php';
		if (!is_array($def) || !isset($def['nombre']) || $def['nombre'] !== $nombre) {
			throw new Exception("asistente: acciones/$nombre.php no devuelve una definicion valida");
		}
		$cache[$nombre] = $def;
	}
	return $cache;
}

function asisAccionesPermitidas(array $s): array {
	$r = array();
	foreach (asisAcciones() as $nombre => $def) {
		if (isset($def['permiso']) && is_callable($def['permiso']) && $def['permiso']($s) === true) { $r[$nombre] = $def; }
	}
	// videos acompaña a las demas: quien no tiene ninguna otra accion (mozo) sigue sin asistente
	return array_keys($r) === array('videos') ? array() : $r;
}

// ---------------- utilidades ----------------
// Textos que manda la IA -> solo caracteres que caben en las tablas latin1 (cp1252: letras con tilde, ñ, €, comillas).
// Un emoji, Ω o 中 en un WHERE contra una columna latin1 da "Illegal mix of collations": se quitan antes de validar,
// asi la vista previa muestra lo que de verdad se guarda. Recorre arrays.
function asisLatin($v) {
	if (is_array($v)) { return array_map('asisLatin', $v); }
	if (!is_string($v)) { return $v; }
	$t = preg_replace('/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{007E}\x{00A0}-\x{00FF}€‚ƒ„…†‡ˆ‰Š‹ŒŽ‘’“”•–—˜™š›œžŸ]/u', '', $v);
	return $t === null ? '' : $t; // null = UTF-8 invalido
}

// Texto libre que se GUARDA y el legacy pinta como HTML (nombres, pies de pagina, mensaje de la carta virtual):
// sin < > " ` ni caracteres de control (salvo salto de linea si $multilinea). Asi una propuesta inyectada no deja
// <img onerror=...> guardado para otros usuarios. ' y & se permiten (D'ONOFRIO, PIZZA & PASTA). null = no sirve.
function asisTextoSeguro($v, bool $multilinea = false): ?string {
	if (!is_string($v)) { return null; }
	$t = trim($v);
	$ctrl = $multilinea ? '\x00-\x09\x0B-\x1F\x7F' : '\x00-\x1F\x7F';
	return preg_match('/[' . $ctrl . '<>"`]/', $t) ? null : $t;
}

// asisTextoSeguro en todos los textos de $v (arreglos anidados incluidos)
function asisDatosSeguros($v): bool {
	if (is_array($v)) { foreach ($v as $x) { if (!asisDatosSeguros($x)) { return false; } } return true; }
	return !is_string($v) || asisTextoSeguro($v, true) !== null;
}

// "S/ 18,50" -> 18.5, "18.5" -> 18.5, 18 -> 18.0; null si no es numero >= 0.
// "1,500" (una coma y 3 cifras) es ambiguo (mil quinientos o uno y medio): null, la IA vuelve a preguntar
function asisNum($v): ?float {
	if (is_int($v) || is_float($v)) {
		return (is_finite((float)$v) && $v >= 0) ? (float)$v : null;
	}
	if (!is_string($v)) { return null; }
	$t = str_replace(' ', '', trim($v));
	$t = preg_replace('/^s\/\.?/i', '', $t);
	if (preg_match('/^\d+,\d{3}$/', $t)) { return null; }
	if (strpos($t, ',') !== false && strpos($t, '.') !== false) {
		$t = str_replace(',', '', $t); // 1,250.00
	} else {
		$t = str_replace(',', '.', $t); // 18,50
	}
	if (!preg_match('/^(\d+(\.\d*)?|\.\d+)$/', $t)) { return null; }
	return (float)$t;
}

function asisUuid(): string {
	$b = random_bytes(16);
	$b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
	$b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
	$h = bin2hex($b);
	return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20, 12);
}

// prepare + execute; xManejoBD::execute no revisa el resultado: aqui un fallo de SQL lanza (tecnico, no AsisError)
function asisQ($bd, string $sql, array $params = array()) {
	$bd->prepare($sql);
	$bd->execute($params);
	if ($bd->stmt->errno) {
		throw new Exception('asistente SQL: ' . $bd->stmt->error);
	}
	return $bd->stmt;
}

// ---------------- sede y topes ----------------
function asisSedeActiva($bd, int $idsede): ?array {
	asisQ($bd, 'SELECT activo, limite_dia FROM asistente_sede WHERE idsede = ?', array($idsede));
	$r = $bd->fetchAll();
	// sin fila = prendido para todos; solo una fila con activo = 0 lo apaga en esa sede
	if (!$r) { return array('activo' => true, 'limite_dia' => null); }
	return array(
		'activo'     => (int)$r[0]['activo'] === 1,
		'limite_dia' => $r[0]['limite_dia'] === null ? null : (int)$r[0]['limite_dia']
	);
}

// Tope de respuestas de IA al mismo tiempo en todo el servidor (todas las sedes): una espera a la IA ocupa un proceso
// PHP-FPM hasta 45 s. Son $max candados con nombre (asis_cupo_1..N); se toma el primero libre. GET_LOCK es de la
// conexion: el que lo toma lo suelta con asisCupoSoltar y, si el proceso muere, MySQL lo suelta solo.
// Devuelve el nombre del candado tomado o null si estan todos ocupados.
// ponytail: recorre los N candados (N <= 50 consultas instantaneas) cuando esta lleno; basta para un servidor.
function asisCupoTomar($bd, int $max): ?string {
	for ($i = 1; $i <= $max; $i++) {
		$n = 'asis_cupo_' . $i;
		asisQ($bd, 'SELECT GET_LOCK(?, 0)', array($n));
		if ((int)$bd->fetchColumn() === 1) { return $n; }
	}
	return null;
}

// Cuenta los usos de hoy: mensajes del usuario (rol 'user') + lecturas de archivo (op=adjunto). Una lectura es la fila
// 'assistant' con contenido VACIO que deja asisAdjuntoTranscribir para sus tokens (ninguna otra respuesta se guarda
// vacia). Asi subir fotos/PDF en bucle tambien choca con el tope. Indices (idsede, fecha) y (fecha).
define('ASIS_SQL_USO_DIA', "fecha >= CURDATE() AND (rol = 'user' OR (rol = 'assistant' AND contenido = ''))");
function asisTopes($bd, array $s, array $cfg): void {
	$sede = asisSedeActiva($bd, (int)$s['idsede']);
	$limite = ($sede !== null && $sede['limite_dia'] !== null) ? $sede['limite_dia'] : (int)$cfg['limite_dia'];
	asisQ($bd, 'SELECT COUNT(*) FROM asistente_mensaje WHERE idsede = ? AND ' . ASIS_SQL_USO_DIA, array((int)$s['idsede']));
	if ((int)$bd->fetchColumn() >= $limite) { throw new AsisError(ASIS_MSG_TOPE); }
	asisQ($bd, 'SELECT COUNT(*) FROM asistente_mensaje WHERE ' . ASIS_SQL_USO_DIA);
	if ((int)$bd->fetchColumn() >= (int)$cfg['limite_global']) { throw new AsisError(ASIS_MSG_TOPE); }
	// un mozo o cajero no se come el tope del local. El administrador (quien configura todo) solo tiene el del local.
	if ((int)$s['rol'] !== 1) {
		asisQ($bd, 'SELECT COUNT(*) FROM asistente_mensaje WHERE idsede = ? AND idusuario = ? AND ' . ASIS_SQL_USO_DIA, array((int)$s['idsede'], (int)$s['idusuario']));
		if ((int)$bd->fetchColumn() >= (int)$cfg['limite_usuario']) { throw new AsisError(ASIS_MSG_TOPE_USUARIO); }
	}
	// freno de gasto real: un mensaje puede pesar mucho mas que otro (archivos, varias vueltas)
	asisQ($bd, 'SELECT IFNULL(SUM(tokens_entrada + tokens_salida), 0) FROM asistente_mensaje WHERE fecha >= CURDATE()', array());
	if ((int)$bd->fetchColumn() >= (int)$cfg['tokens_global']) {
		error_log('asistente: tope global de tokens del dia alcanzado');
		throw new AsisError(ASIS_MSG_TOPE);
	}
}

// CALL a un procedimiento: consume todos sus resultados (si no, la siguiente consulta falla) y devuelve las filas del
// ultimo SELECT. Corre dentro de la transaccion del asistente: los procedimientos usados no hacen COMMIT.
function asisCall($bd, string $sql, array $params = array()): array {
	asisQ($bd, $sql, $params);
	$filas = array();
	do {
		$r = $bd->stmt->get_result();
		if ($r) { $filas = $r->fetch_all(MYSQLI_ASSOC); }
	} while ($bd->stmt->more_results() && $bd->stmt->next_result());
	if ($bd->stmt->errno) { throw new Exception('asistente SQL: ' . $bd->stmt->error); }
	return $filas;
}

// ---------------- historial ----------------
function asisMensajeGuardar($bd, array $s, string $idconv, string $rol, string $texto, int $tin = 0, int $tout = 0): void {
	if ($rol !== 'user' && $rol !== 'assistant') { throw new InvalidArgumentException("asistente: rol invalido $rol"); }
	asisQ($bd, 'INSERT INTO asistente_mensaje (idconversacion, idsede, idusuario, rol, contenido, tokens_entrada, tokens_salida, fecha)
		VALUES (?, ?, ?, ?, ?, ?, ?, NOW())',
		array($idconv, (int)$s['idsede'], (int)$s['idusuario'], $rol, $texto, $tin, $tout));
}

// ultimos $n mensajes de la conversacion (solo de esa sede y usuario), en orden cronologico
function asisHistorial($bd, array $s, string $idconv, int $n = 20): array {
	asisQ($bd, 'SELECT rol, contenido FROM asistente_mensaje WHERE idconversacion = ? AND idsede = ? AND idusuario = ?
		ORDER BY id DESC LIMIT ?', array($idconv, (int)$s['idsede'], (int)$s['idusuario'], max(1, $n)));
	$r = array();
	foreach (array_reverse($bd->fetchAll()) as $f) { $r[] = array('rol' => $f['rol'], 'texto' => $f['contenido']); }
	return $r;
}

// ---------------- acciones pendientes ----------------
function asisAccionGuardar($bd, array $s, string $idconv, string $accion, array $datos): int {
	asisQ($bd, "INSERT INTO asistente_accion (idconversacion, idsede, idusuario, accion, datos, estado, fecha_crea)
		VALUES (?, ?, ?, ?, ?, 'pendiente', NOW())",
		array($idconv, (int)$s['idsede'], (int)$s['idusuario'], $accion, json_encode($datos, ASIS_JSON_BD)));
	return (int)$bd->lastInsertId();
}

// Marca la accion como 'hecha' (una sola vez, solo su dueno, solo si no vencio) y devuelve sus datos.
// Llamar DENTRO de la transaccion de ejecutar: si ejecutar falla, el rollback la deja 'pendiente'.
function asisAccionTomar($bd, array $s, int $idaccion): array {
	$st = asisQ($bd, "UPDATE asistente_accion SET estado = 'hecha', fecha_ejecuta = NOW()
		WHERE idaccion = ? AND idsede = ? AND idusuario = ? AND estado = 'pendiente'
		AND fecha_crea >= NOW() - INTERVAL " . ASIS_ACCION_MINUTOS . " MINUTE",
		array($idaccion, (int)$s['idsede'], (int)$s['idusuario']));
	$tomada = $st->affected_rows === 1;

	asisQ($bd, 'SELECT idaccion, idsede, idusuario, accion, datos, estado, idconversacion FROM asistente_accion WHERE idaccion = ?', array($idaccion));
	$r = $bd->fetchAll();
	$f = $r ? $r[0] : null;
	if (!$f || (int)$f['idsede'] !== (int)$s['idsede'] || (int)$f['idusuario'] !== (int)$s['idusuario']) {
		throw new AsisError('No encontré esa acción.');
	}
	if (!$tomada) {
		if ($f['estado'] === 'hecha') { throw new AsisError('Esta acción ya se hizo.'); }
		if ($f['estado'] === 'cancelada') { throw new AsisError('Esta acción fue cancelada.'); }
		if ($f['estado'] === 'error') { throw new AsisError('Esta acción no se pudo hacer. Pídemelo de nuevo.'); }
		throw new AsisError('Pasó mucho tiempo. Pídemelo de nuevo.'); // pendiente pero vencida
	}
	$datos = json_decode($f['datos'], true);
	return array(
		'idaccion'       => (int)$f['idaccion'],
		'accion'         => $f['accion'],
		'datos'          => is_array($datos) ? $datos : array(),
		'idconversacion' => $f['idconversacion']
	);
}

// 'cancelada' o 'error' (solo si sigue pendiente)
function asisAccionCerrar($bd, array $s, int $idaccion, string $estado, string $resultado): void {
	if ($estado !== 'cancelada' && $estado !== 'error') { throw new InvalidArgumentException("asistente: estado invalido $estado"); }
	asisQ($bd, "UPDATE asistente_accion SET estado = ?, resultado = ?, fecha_ejecuta = NOW()
		WHERE idaccion = ? AND idsede = ? AND idusuario = ? AND estado = 'pendiente'",
		array($estado, $resultado, $idaccion, (int)$s['idsede'], (int)$s['idusuario']));
}
