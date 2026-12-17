<?php
// Asistente IA - accion encuestas: crea, cambia, publica y archiva encuestas de satisfaccion como Lanzar Encuesta
// (app/page/x-encuesta.html -> bdphp/log_encuesta.php ops crear/guardar/publicacion-guardar/archivar; migraciones 031-033).
// Mismas reglas que log_encuesta.php (no se puede incluir: sus ops cortan con exit): 5 tipos de pregunta, max 20,
// opcion con 2-10 opciones; con respuestas, cambiar crea una version nueva y la anterior queda archivada; una encuesta
// activa por (sede, canal): publicar reemplaza a la que ocupaba el canal; un no-admin no toca encuestas que corren en
// otras sedes. El bot publica solo en la sede de la sesion (varias sedes: pantalla Lanzar Encuesta).
// Resultados: % de satisfaccion en Lanzar Encuesta; detalle en indicadores.papaya.com.pe > Encuestas. El boton
// Indicadores del panel lee las encuestas VIEJAS (encuesta_*), no estas.
require_once __DIR__ . '/../../encuesta_plantillas.php';

defined('ENC_ASIS_URL') || define('ENC_ASIS_URL', 'https://encuesta.papaya.com.pe/'); // = ENC_URL_BASE de log_encuesta.php
$ENC_TIPO = array('csat' => 'caritas del 1 al 5', 'nps' => 'nota del 0 al 10, recomendación', 'ces' => 'qué tan fácil, del 1 al 7',
	'opcion' => 'elegir una opción', 'texto' => 'comentario libre');
$ENC_CANAL = array('qr_local' => 'QR impreso en el local', 'ticket' => 'QR en el comprobante', 'kiosko' => 'Tablet en el local',
	'whatsapp' => 'Link en WhatsApp');
// que hacer despues de publicar (resumen de la guia de cada canal en x-encuesta.html ENC_CANALES)
$ENC_PASO = array(
	'qr_local' => 'QR impreso: pulsa "Abrir la encuesta" aquí abajo y luego Descargar PDF; imprímelo (A5) y ponlo en caja, mesas o puerta.',
	'ticket' => 'QR en el comprobante: no hay que hacer nada, sale solo al pie de cada boleta, factura o ticket. Pide al mozo que lo mencione al entregar la cuenta.',
	'kiosko' => 'Tablet: abre %s en la tablet, ponla en pantalla completa y déjala en la salida o junto a caja.',
	'whatsapp' => 'WhatsApp: con WhatsApp vinculado, el link se agrega solo al mensaje del comprobante cuando registras el teléfono del cliente al cobrar.');
defined('ENC_ASIS_RESULTADOS') || define('ENC_ASIS_RESULTADOS', 'Los resultados: en Lanzar Encuesta ves el % de satisfacción de cada encuesta; el detalle y los comentarios, en "Ver resultados" (indicadores, sección Encuestas).');
defined('ENC_ASIS_INDICADORES') || define('ENC_ASIS_INDICADORES', 'https://indicadores.papaya.com.pe');

$encEsAdmin = function (array $s) { return (int)$s['rol'] === 1; };
$encSat = function ($csat, $nps) {
	if ($csat !== null && $csat !== '') { return round(((float)$csat - 1) / 4 * 100) . '%'; }
	if ($nps !== null && $nps !== '') { return round((float)$nps / 10 * 100) . '%'; }
	return 'sin respuestas';
};
// ultima version vigente de la org (las archivadas no se tocan)
$encBuscar = function ($bd, array $s, $id) {
	if (!(is_int($id) || (is_string($id) && ctype_digit(trim($id)))) || (int)$id <= 0) { return null; }
	asisQ($bd, "SELECT idenc_encuesta, idenc_raiz, version, nombre, texto_inicio, texto_fin, estado FROM enc_encuesta
		WHERE idenc_encuesta = ? AND idorg = ? AND estado <> 'archivada'", array((int)$id, (int)$s['idorg']));
	$r = $bd->fetchAll();
	return $r ? $r[0] : null;
};
$encPreguntas = function ($bd, int $id) {
	asisQ($bd, 'SELECT tipo, texto, obligatorio, opciones FROM enc_pregunta WHERE idenc_encuesta = ? ORDER BY orden', array($id));
	return array_map(function ($p) {
		return array('tipo' => $p['tipo'], 'texto' => $p['texto'], 'obligatorio' => (int)$p['obligatorio'],
			'opciones' => $p['opciones'] ? json_decode($p['opciones'], true) : array());
	}, $bd->fetchAll());
};
$encCanalesSede = function ($bd, array $s, int $id) {
	asisQ($bd, 'SELECT canal FROM enc_publicacion WHERE idenc_encuesta = ? AND idsede = ? AND activa = 1 ORDER BY canal', array($id, (int)$s['idsede']));
	return array_map(function ($f) { return $f['canal']; }, $bd->fetchAll());
};
$encTexto = function ($v, int $max, string $que) {
	if ($v === null) { return ''; }
	if (!is_string($v)) { return array('error' => "$que: escribe el texto."); }
	$t = trim(preg_replace('/\s+/u', ' ', $v));
	if (asisTextoSeguro($t) === null) { return array('error' => "$que: sin los signos < > \" `."); }
	if (mb_strlen($t, 'UTF-8') > $max) { return array('error' => "$que: máximo $max letras."); }
	return $t;
};
// como validarPreguntas de log_encuesta.php
$encValidarPreguntas = function ($lista) use ($ENC_TIPO, $encTexto) {
	if (!is_array($lista) || !$lista) { return array('error' => 'La encuesta necesita al menos una pregunta.'); }
	if (count($lista) > 20) { return array('error' => 'Máximo 20 preguntas por encuesta.'); }
	$out = array();
	foreach (array_values($lista) as $i => $p) {
		$n = $i + 1;
		$tipo = is_array($p) && isset($p['tipo']) && is_string($p['tipo']) ? $p['tipo'] : '';
		if (!isset($ENC_TIPO[$tipo])) { return array('error' => "Pregunta $n: el tipo debe ser csat, nps, ces, opcion o texto."); }
		$txt = $encTexto(isset($p['texto']) ? $p['texto'] : '', 200, "Pregunta $n");
		if (is_array($txt)) { return $txt; }
		if ($txt === '') { return array('error' => "Pregunta $n: falta el texto de la pregunta."); }
		$ops = array();
		if ($tipo === 'opcion') {
			foreach ((isset($p['opciones']) && is_array($p['opciones']) ? $p['opciones'] : array()) as $o) {
				$o = $encTexto(is_scalar($o) ? (string)$o : '', 60, "Pregunta $n, opción");
				if (is_array($o)) { return $o; }
				if ($o !== '' && !in_array($o, $ops, true)) { $ops[] = $o; }
			}
			if (count($ops) < 2 || count($ops) > 10) { return array('error' => "Pregunta $n: pon entre 2 y 10 opciones distintas."); }
		}
		$obl = !isset($p['obligatorio']) || $p['obligatorio'] === true || $p['obligatorio'] === 1 || $p['obligatorio'] === '1';
		$out[] = array('tipo' => $tipo, 'texto' => $txt, 'obligatorio' => $obl ? 1 : 0, 'opciones' => $ops);
	}
	return $out;
};
$encCanales = function ($v) use ($ENC_CANAL) {
	if ($v === null) { return null; }
	if (!is_array($v)) { return array('error' => 'canales va como lista: qr_local, ticket, kiosko, whatsapp.'); }
	$c = array();
	foreach ($v as $x) {
		if (!is_string($x) || !isset($ENC_CANAL[$x])) { return array('error' => 'Canal no válido. Usa qr_local, ticket, kiosko o whatsapp.'); }
		$c[$x] = true;
	}
	ksort($c);
	return array_keys($c);
};

$armar = function ($bd, array $s, array $datos) use ($ENC_TIPO, $ENC_CANAL, $encEsAdmin, $encBuscar, $encPreguntas, $encCanalesSede, $encTexto, $encValidarPreguntas, $encCanales) {
	$err = function ($m) { return array('errores' => array($m)); };
	$op = isset($datos['operacion']) && is_string($datos['operacion']) ? $datos['operacion'] : '';
	if (!in_array($op, array('crear', 'cambiar', 'publicar', 'archivar'), true)) { return $err('¿Crear, cambiar, publicar o archivar una encuesta?'); }
	$norm = array('operacion' => $op);
	$filas = array(); $avisos = array();
	$enc = null;

	if ($op !== 'crear') {
		$enc = $encBuscar($bd, $s, isset($datos['idencuesta']) ? $datos['idencuesta'] : null);
		if ($enc === null) { return $err('No encontré esa encuesta. Usa listar_encuestas.'); }
		$norm['idencuesta'] = (int)$enc['idenc_encuesta'];
		// un no-admin no cambia lo que corre en otras sedes (exigirSoloMiSede)
		if ($op !== 'publicar' && !$encEsAdmin($s)) {
			asisQ($bd, 'SELECT COUNT(*) FROM enc_publicacion WHERE idenc_encuesta = ? AND activa = 1 AND idsede <> ?', array((int)$enc['idenc_encuesta'], (int)$s['idsede']));
			if ((int)$bd->fetchColumn() > 0) { return $err('Esa encuesta corre en otros locales: solo un administrador puede cambiarla.'); }
		}
		$filas[] = array('Encuesta', $enc['nombre']);
	}

	$plan = array('op' => $op, 'enc' => $enc);
	if ($op === 'crear' || $op === 'cambiar') {
		$tpl = null;
		if ($op === 'crear' && isset($datos['plantilla']) && $datos['plantilla'] !== '') {
			foreach (encPlantillas() as $t) { if ($t['clave'] === $datos['plantilla']) { $tpl = $t; } }
			if ($tpl === null) { return $err('Esa plantilla no existe. Usa plantillas_encuesta.'); }
			$norm['plantilla'] = $tpl['clave'];
		}
		$base = $tpl !== null ? $tpl : ($enc !== null
			? array('nombre' => $enc['nombre'], 'texto_inicio' => (string)$enc['texto_inicio'], 'texto_fin' => (string)$enc['texto_fin'],
				'preguntas' => $encPreguntas($bd, (int)$enc['idenc_encuesta']))
			: array('nombre' => '', 'texto_inicio' => '', 'texto_fin' => 'Gracias por tu tiempo.', 'preguntas' => null));
		$campos = array('nombre' => array(120, 'Nombre'), 'texto_inicio' => array(300, 'Bienvenida'), 'texto_fin' => array(300, 'Despedida'));
		foreach ($campos as $k => $c) {
			if (!array_key_exists($k, $datos) || $datos[$k] === null) { continue; }
			$t = $encTexto($datos[$k], $c[0], $c[1]);
			if (is_array($t)) { return $err($t['error']); }
			$base[$k] = $t; $norm[$k] = $t;
		}
		if ($base['nombre'] === '') { return $err('Ponle un nombre a la encuesta (por ejemplo "Satisfacción en el local").'); }
		if (isset($datos['preguntas']) && $datos['preguntas'] !== null) { $base['preguntas'] = $datos['preguntas']; }
		$pre = $encValidarPreguntas($base['preguntas']);
		if (isset($pre['error'])) { return $err($pre['error'] === 'La encuesta necesita al menos una pregunta.' ? 'Dime las preguntas o elige una plantilla (plantillas_encuesta).' : $pre['error']); }
		if (isset($datos['preguntas']) && $datos['preguntas'] !== null) { $norm['preguntas'] = $pre; }
		$plan['nombre'] = $base['nombre']; $plan['inicio'] = (string)$base['texto_inicio']; $plan['fin'] = (string)$base['texto_fin']; $plan['preguntas'] = $pre;

		if ($op === 'crear') { $filas[] = array('Encuesta', $base['nombre'] . ' (nueva)'); }
		elseif (isset($norm['nombre']) && $norm['nombre'] !== $enc['nombre']) { $filas[] = array('Nombre nuevo', $norm['nombre']); }
		if ($plan['inicio'] !== '') { $filas[] = array('Bienvenida', $plan['inicio']); }
		if ($plan['fin'] !== '') { $filas[] = array('Despedida', $plan['fin']); }
		foreach ($pre as $i => $p) {
			$filas[] = array('Pregunta ' . ($i + 1), $p['texto'] . ' (' . $ENC_TIPO[$p['tipo']] . ($p['tipo'] === 'opcion' ? ': ' . implode(' / ', $p['opciones']) : '')
				. ($p['obligatorio'] ? '' : ', opcional') . ')');
		}
		if ($op === 'cambiar') {
			asisQ($bd, 'SELECT COUNT(*) FROM enc_respuesta WHERE idenc_encuesta = ?', array((int)$enc['idenc_encuesta']));
			$plan['versionar'] = (int)$bd->fetchColumn() > 0;
			if ($plan['versionar']) { $avisos[] = 'Ya tiene respuestas: se guarda como versión nueva y las respuestas anteriores no se mezclan con las nuevas'; }
		}
	}

	// canales en ESTE local: crear (opcional) o publicar (lista exacta; vacia = la quita de este local)
	$canales = $encCanales(array_key_exists('canales', $datos) ? $datos['canales'] : null);
	if (isset($canales['error'])) { return $err($canales['error']); }
	if ($op === 'publicar' && $canales === null) { return $err('¿En qué canales? qr_local, ticket, kiosko o whatsapp (lista vacía = quitarla de este local).'); }
	if ($op === 'archivar') { $canales = null; }
	if ($canales !== null) {
		$norm['canales'] = $canales;
		$antes = $enc !== null ? $encCanalesSede($bd, $s, (int)$enc['idenc_encuesta']) : array();
		$plan['canales'] = $canales;
		$nombres = function ($l) use ($ENC_CANAL) { return implode(', ', array_map(function ($c) use ($ENC_CANAL) { return $ENC_CANAL[$c]; }, $l)); };
		if ($canales) { $filas[] = array('Se publica en', $nombres($canales)); }
		$quita = array_values(array_diff($antes, $canales));
		if ($quita) { $filas[] = array('Se quita de', $nombres($quita)); }
		if ($op === 'publicar' && !$canales && !$antes) { return $err('Esa encuesta no está publicada en este local.'); }
		if ($op === 'publicar' && $canales === $antes) { return $err('Ya está publicada así. No hay nada que cambiar.'); }
		foreach (array_diff($canales, $antes) as $c) {
			asisQ($bd, 'SELECT e.nombre FROM enc_publicacion p JOIN enc_encuesta e ON e.idenc_encuesta = p.idenc_encuesta
				WHERE p.idsede = ? AND p.canal = ? AND p.activa = 1 LIMIT 1', array((int)$s['idsede'], $c));
			$r = $bd->fetchAll();
			if ($r) { $avisos[] = "En {$ENC_CANAL[$c]} reemplaza a \"{$r[0]['nombre']}\" (una encuesta por canal)"; }
		}
	}
	if ($op === 'archivar') {
		$filas[] = array('Se archiva', 'deja de verse en todos los canales y locales; sus resultados se guardan');
	}
	$titulo = array('crear' => 'Crear encuesta', 'cambiar' => 'Cambiar encuesta', 'publicar' => 'Publicar encuesta', 'archivar' => 'Archivar encuesta')[$op];
	return array('datos' => $norm, 'plan' => $plan,
		'vista_previa' => array('titulo' => $titulo, 'filas' => $filas, 'avisos' => $avisos, 'campos' => (object)array()));
};

// escritura (dentro de la transaccion del asistente), como log_encuesta.php
$encInsertarPreguntas = function ($bd, int $id, array $pre) {
	foreach ($pre as $i => $p) {
		asisQ($bd, "INSERT INTO enc_pregunta (idenc_encuesta, orden, tipo, texto, obligatorio, opciones) VALUES (?, ?, ?, ?, ?, NULLIF(?, ''))",
			array($id, $i + 1, $p['tipo'], $p['texto'], $p['obligatorio'], $p['opciones'] ? json_encode($p['opciones'], JSON_UNESCAPED_UNICODE) : ''));
	}
};
$encRecalcular = function ($bd, int $id) {
	asisQ($bd, "UPDATE enc_encuesta e SET e.estado = IF(EXISTS(SELECT 1 FROM enc_publicacion p WHERE p.idenc_encuesta = e.idenc_encuesta AND p.activa = 1), 'activa', 'borrador')
		WHERE e.idenc_encuesta = ? AND e.estado <> 'archivada'", array($id));
};

return array(
	'nombre' => 'encuestas',
	'descripcion' => 'Encuestas de satisfacción para los clientes (Lanzar Encuesta). operacion "crear": desde una plantilla '
		. '(plantillas_encuesta) o con nombre + preguntas; con canales la publica en este local en la misma tarjeta. "cambiar": '
		. 'idencuesta + lo que cambia (preguntas = la lista COMPLETA nueva). "publicar": idencuesta + canales = lista exacta de '
		. 'canales en este local (vacía = quitarla de este local). "archivar": idencuesta. Tipos de pregunta: csat (caritas 1 a 5, '
		. 'para "¿cómo fue...?"), nps (0 a 10, "¿nos recomendarías?"), ces (1 a 7, "¿qué tan fácil fue...?"), opcion (2 a 10 '
		. 'opciones), texto (comentario libre); máximo 20, cortas (2 a 4 es lo ideal). Canales: qr_local (cartel con QR en mesas o '
		. 'caja), ticket (QR al pie del comprobante, liga la respuesta a la venta y al mozo), kiosko (tablet en la salida), whatsapp '
		. '(link con el comprobante por WhatsApp). Si no dicen dónde publicarla, pregúntalo con preguntar y varias=true (puede elegir más de un canal; los 4 canales como opciones). Una encuesta por canal: '
		. 'publicar reemplaza a la que estaba. Si preguntan dónde ver los resultados: en Lanzar Encuesta el % de satisfacción y en '
		. 'indicadores.papaya.com.pe, sección Encuestas, el detalle y los comentarios (el botón Indicadores del panel muestra las '
		. 'encuestas antiguas, no estas).',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'operacion' => array('type' => 'string', 'enum' => array('crear', 'cambiar', 'publicar', 'archivar')),
			'idencuesta' => array('type' => 'integer', 'description' => 'cambiar/publicar/archivar: de listar_encuestas'),
			'plantilla' => array('type' => 'string', 'description' => 'crear: clave de plantillas_encuesta (local, nps, delivery, express)'),
			'nombre' => array('type' => 'string', 'description' => 'máximo 120 letras'),
			'texto_inicio' => array('type' => 'string', 'description' => 'bienvenida, opcional, máximo 300'),
			'texto_fin' => array('type' => 'string', 'description' => 'despedida, máximo 300'),
			'preguntas' => array('type' => 'array', 'description' => 'lista completa, en orden', 'items' => array('type' => 'object', 'properties' => array(
				'tipo' => array('type' => 'string', 'enum' => array('csat', 'nps', 'ces', 'opcion', 'texto')),
				'texto' => array('type' => 'string', 'description' => 'máximo 200 letras'),
				'obligatorio' => array('type' => 'boolean', 'description' => 'por defecto true; los comentarios suelen ir opcionales'),
				'opciones' => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'solo tipo opcion: 2 a 10')),
				'required' => array('tipo', 'texto'))),
			'canales' => array('type' => 'array', 'items' => array('type' => 'string', 'enum' => array('qr_local', 'ticket', 'kiosko', 'whatsapp')))
		),
		'required' => array('operacion')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'C6') || asisTieneAcc((string)$s['acc'], 'A13');
	},
	'consultas' => array(
		'listar_encuestas' => array(
			'descripcion' => 'Encuestas de la empresa (sin las archivadas): preguntas, respuestas, satisfacción y canales donde corre en este local.',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) use ($encSat) {
				asisQ($bd, "SELECT e.idenc_encuesta, e.nombre, e.estado,
						(SELECT COUNT(*) FROM enc_pregunta p WHERE p.idenc_encuesta = e.idenc_encuesta) AS n_preguntas,
						(SELECT COUNT(*) FROM enc_respuesta r JOIN enc_encuesta v ON v.idenc_encuesta = r.idenc_encuesta WHERE v.idenc_raiz = e.idenc_raiz) AS n_respuestas,
						(SELECT AVG(r.csat_prom) FROM enc_respuesta r JOIN enc_encuesta v ON v.idenc_encuesta = r.idenc_encuesta WHERE v.idenc_raiz = e.idenc_raiz) AS csat,
						(SELECT AVG(r.nps_valor) FROM enc_respuesta r JOIN enc_encuesta v ON v.idenc_encuesta = r.idenc_encuesta WHERE v.idenc_raiz = e.idenc_raiz) AS nps,
						(SELECT GROUP_CONCAT(p.canal ORDER BY p.canal) FROM enc_publicacion p WHERE p.idenc_encuesta = e.idenc_encuesta AND p.activa = 1 AND p.idsede = ?) AS canales
					FROM enc_encuesta e WHERE e.idorg = ? AND e.estado <> 'archivada'
					ORDER BY e.idenc_encuesta DESC LIMIT 50", array((int)$s['idsede'], (int)$s['idorg']));
				return array_map(function ($f) use ($encSat) {
					return array('idencuesta' => (int)$f['idenc_encuesta'], 'nombre' => $f['nombre'], 'publicada' => $f['estado'] === 'activa',
						'preguntas' => (int)$f['n_preguntas'], 'respuestas' => (int)$f['n_respuestas'], 'satisfaccion' => $encSat($f['csat'], $f['nps']),
						'canales_en_este_local' => $f['canales'] ? explode(',', $f['canales']) : array());
				}, $bd->fetchAll());
			}
		),
		'ver_encuesta' => array(
			'descripcion' => 'Una encuesta: textos, preguntas y link de cada canal donde corre en este local.',
			'esquema' => array('type' => 'object', 'properties' => array('idencuesta' => array('type' => 'integer')), 'required' => array('idencuesta')),
			'fn' => function ($bd, array $s, array $args) use ($encBuscar, $encPreguntas) {
				$e = $encBuscar($bd, $s, isset($args['idencuesta']) ? $args['idencuesta'] : null);
				if ($e === null) { return array('error' => 'No encontré esa encuesta.'); }
				asisQ($bd, 'SELECT p.canal, CONCAT(?, cs.token) AS link FROM enc_publicacion p
					LEFT JOIN enc_canal_sede cs ON cs.idsede = p.idsede AND cs.canal = p.canal
					WHERE p.idenc_encuesta = ? AND p.idsede = ? AND p.activa = 1', array(ENC_ASIS_URL, (int)$e['idenc_encuesta'], (int)$s['idsede']));
				$canales = $bd->fetchAll(); // leer antes de la siguiente consulta (una sola sentencia abierta a la vez)
				return array('idencuesta' => (int)$e['idenc_encuesta'], 'nombre' => $e['nombre'], 'bienvenida' => (string)$e['texto_inicio'],
					'despedida' => (string)$e['texto_fin'], 'preguntas' => $encPreguntas($bd, (int)$e['idenc_encuesta']), 'canales_en_este_local' => $canales);
			}
		),
		'plantillas_encuesta' => array(
			'descripcion' => 'Plantillas listas para crear una encuesta (clave, para qué sirve y sus preguntas).',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) {
				return array_map(function ($t) {
					return array('clave' => $t['clave'], 'nombre' => $t['nombre'], 'para' => $t['para'],
						'preguntas' => array_map(function ($p) { return $p['texto']; }, $t['preguntas']));
				}, encPlantillas());
			}
		)
	),
	'validar' => function ($bd, array $s, array $datos) use ($armar) {
		$r = $armar($bd, $s, $datos);
		if (isset($r['errores'])) { return array('errores' => $r['errores']); }
		return array('datos' => $r['datos'], 'vista_previa' => $r['vista_previa']);
	},
	'ejecutar' => function ($bd, array $s, array $datos, array $extra) use ($armar, $encInsertarPreguntas, $encRecalcular, $encCanalesSede, $ENC_PASO) {
		$r = $armar($bd, $s, $datos);
		if (isset($r['errores'])) { throw new AsisError($r['errores'][0]); }
		$p = $r['plan'];
		$o = (int)$s['idorg']; $sd = (int)$s['idsede']; $us = (int)$s['idusuario'];
		$id = $p['enc'] !== null ? (int)$p['enc']['idenc_encuesta'] : 0;
		if ($p['enc'] !== null) {
			// bloquearVigente: si otra persona la versiono o archivo despues de la tarjeta, se para
			asisQ($bd, 'SELECT estado FROM enc_encuesta WHERE idenc_encuesta = ? FOR UPDATE', array($id));
			if ($bd->fetchColumn() === 'archivada') { throw new AsisError('Otra persona acaba de modificar esa encuesta. Vuelve a pedirlo.'); }
		}

		if ($p['op'] === 'crear') {
			asisQ($bd, "INSERT INTO enc_encuesta (idorg, idenc_raiz, version, nombre, texto_inicio, texto_fin, estado, idusuario_crea, creado_en)
				VALUES (?, NULL, 1, ?, NULLIF(?, ''), NULLIF(?, ''), 'borrador', ?, NOW())", array($o, $p['nombre'], $p['inicio'], $p['fin'], $us));
			$id = (int)$bd->lastInsertId();
			asisQ($bd, 'UPDATE enc_encuesta SET idenc_raiz = idenc_encuesta WHERE idenc_encuesta = ?', array($id));
			$encInsertarPreguntas($bd, $id, $p['preguntas']);
		} elseif ($p['op'] === 'cambiar' && empty($p['versionar'])) {
			asisQ($bd, "UPDATE enc_encuesta SET nombre = ?, texto_inicio = NULLIF(?, ''), texto_fin = NULLIF(?, '') WHERE idenc_encuesta = ? AND idorg = ?",
				array($p['nombre'], $p['inicio'], $p['fin'], $id, $o));
			asisQ($bd, 'DELETE FROM enc_pregunta WHERE idenc_encuesta = ?', array($id));
			$encInsertarPreguntas($bd, $id, $p['preguntas']);
		} elseif ($p['op'] === 'cambiar') {
			// con respuestas: version nueva; las publicaciones activas pasan a ella y la anterior se archiva
			$raiz = (int)$p['enc']['idenc_raiz'];
			asisQ($bd, 'SELECT MAX(version) + 1 FROM enc_encuesta WHERE idenc_raiz = ? FOR UPDATE', array($raiz));
			$version = (int)$bd->fetchColumn();
			asisQ($bd, "INSERT INTO enc_encuesta (idorg, idenc_raiz, version, nombre, texto_inicio, texto_fin, estado, idusuario_crea, creado_en)
				VALUES (?, ?, ?, ?, NULLIF(?, ''), NULLIF(?, ''), ?, ?, NOW())",
				array($o, $raiz, $version, $p['nombre'], $p['inicio'], $p['fin'], $p['enc']['estado'], $us));
			$nuevo = (int)$bd->lastInsertId();
			$encInsertarPreguntas($bd, $nuevo, $p['preguntas']);
			asisQ($bd, 'UPDATE enc_publicacion SET idenc_encuesta = ? WHERE idenc_encuesta = ? AND activa = 1', array($nuevo, $id));
			asisQ($bd, "UPDATE enc_encuesta SET estado = 'archivada' WHERE idenc_encuesta = ?", array($id));
			$id = $nuevo;
		} elseif ($p['op'] === 'archivar') {
			asisQ($bd, 'UPDATE enc_publicacion SET activa = 0 WHERE idenc_encuesta = ? AND activa = 1', array($id));
			asisQ($bd, "UPDATE enc_encuesta SET estado = 'archivada' WHERE idenc_encuesta = ? AND idorg = ?", array($id, $o));
			return array('texto' => "Listo. \"{$p['enc']['nombre']}\" quedó archivada: ya no se ve en ningún canal. Sus resultados se guardan.", 'refrescar' => 'encuestas');
		}

		$nuevos = array(); $links = array();
		if (isset($p['canales'])) {
			// como publicacion-guardar, solo en este local
			$antes = $encCanalesSede($bd, $s, $id);
			foreach (array_diff($antes, $p['canales']) as $c) {
				asisQ($bd, 'UPDATE enc_publicacion SET activa = 0 WHERE idenc_encuesta = ? AND idsede = ? AND canal = ? AND activa = 1', array($id, $sd, $c));
			}
			$tocadas = array($id => true);
			foreach (array_diff($p['canales'], $antes) as $c) {
				asisQ($bd, 'SELECT idenc_encuesta FROM enc_publicacion WHERE idsede = ? AND canal = ? AND activa = 1 FOR UPDATE', array($sd, $c));
				foreach ($bd->fetchAll() as $pv) { $tocadas[(int)$pv['idenc_encuesta']] = true; }
				asisQ($bd, 'UPDATE enc_publicacion SET activa = 0 WHERE idsede = ? AND canal = ? AND activa = 1', array($sd, $c));
				asisQ($bd, 'INSERT INTO enc_publicacion (idenc_encuesta, idorg, idsede, canal, activa, creado_en, idusuario_crea) VALUES (?, ?, ?, ?, 1, NOW(), ?)',
					array($id, $o, $sd, $c, $us));
				// link fijo del par sede+canal: los QR ya impresos siguen sirviendo
				asisQ($bd, 'INSERT IGNORE INTO enc_canal_sede (idsede, canal, token, idorg, creado_en) VALUES (?, ?, ?, ?, NOW())',
					array($sd, $c, bin2hex(random_bytes(12)), $o));
				$nuevos[] = $c;
			}
			foreach (array_keys($tocadas) as $x) { $encRecalcular($bd, $x); }
			if (in_array('kiosko', $nuevos, true)) {
				asisQ($bd, "SELECT CONCAT(?, token) FROM enc_canal_sede WHERE idsede = ? AND canal = 'kiosko'", array(ENC_ASIS_URL, $sd));
				$links['kiosko'] = (string)$bd->fetchColumn();
			}
		}

		$nombre = isset($p['nombre']) ? $p['nombre'] : $p['enc']['nombre'];
		$hecho = array('crear' => "Listo. Se creó la encuesta \"$nombre\"", 'cambiar' => "Listo. La encuesta \"$nombre\" quedó cambiada",
			'publicar' => "Listo. \"$nombre\" quedó publicada así en este local")[$p['op']];
		if ($p['op'] === 'publicar' && !$p['canales']) { $hecho = "Listo. \"$nombre\" ya no se muestra en este local"; }
		$texto = $hecho . '.';
		if ($nuevos) {
			$texto .= ' Lo que falta:';
			foreach ($nuevos as $i => $c) { $texto .= ' ' . ($i + 1) . ') ' . sprintf($ENC_PASO[$c], isset($links[$c]) ? $links[$c] : ''); }
		} elseif ($p['op'] === 'crear') {
			$texto .= ' Aún no está publicada: dime en qué canal la ponemos (QR impreso, QR en el comprobante, tablet o WhatsApp).';
		}
		if ($p['op'] !== 'publicar' || $p['canales']) { $texto .= ' ' . ENC_ASIS_RESULTADOS; }
		// botones: la encuesta abierta en su pestaña Publicacion (QR, link, cartel) y los resultados. Ruta segun el acceso
		// (el guard del router resuelve un codigo por ruta: /lanzar_encuesta = A13, /encuesta = C6)
		$ruta = ((int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'A13')) ? 'lanzar_encuesta' : 'encuesta';
		$enlaces = array(array('texto' => 'Abrir la encuesta (QR y cartel)', 'ruta' => "#/$ruta?enc=$id&tab=publicacion"),
			array('texto' => 'Ver resultados', 'url' => ENC_ASIS_INDICADORES));
		return array('texto' => $texto, 'refrescar' => 'encuestas', 'enlaces' => $enlaces);
	}
);
