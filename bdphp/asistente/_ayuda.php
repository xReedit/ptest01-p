<?php
// Manual del asistente: bdphp/asistente/conocimiento/manual.md, un "## Titulo" por proceso (variantes en "###").
// En el prompt va solo el indice de titulos; la IA lee la seccion que necesita con la herramienta leer_ayuda.
// ponytail: busqueda por titulo, sin embeddings. Si el manual crece a miles de secciones o los titulos no alcanzan,
// agregar una busqueda por palabras dentro del texto.
define('ASIS_AYUDA_MAX', 12000); // caracteres por seccion que recibe la IA (tope de costo)
define('ASIS_AYUDA_NO_ESTA', 'Eso aún no lo tengo. Usa el botón Hablar con soporte.');

// texto .md -> array(titulo => array('sub' => [subtitulos ###], 'texto' => seccion completa)). Lo de antes del primer ## se ignora.
function asisAyudaSecciones(string $md): array {
	$r = array(); $t = null;
	foreach (preg_split('/\R/u', $md) as $l) {
		if (preg_match('/^##\s+(.+?)\s*#*\s*$/u', $l, $m)) {
			$t = $m[1];
			if (!isset($r[$t])) { $r[$t] = array('sub' => array(), 'texto' => ''); }
		} elseif ($t === null) {
			continue;
		} elseif (preg_match('/^###\s+(.+?)\s*#*\s*$/u', $l, $m)) {
			$r[$t]['sub'][] = $m[1];
		}
		if ($t !== null) { $r[$t]['texto'] .= $l . "\n"; }
	}
	foreach ($r as $k => $v) { $r[$k]['texto'] = trim($v['texto']); }
	return $r;
}

// archivo -> secciones (una lectura por request); sin archivo o vacio -> array()
function asisAyudaCargar(string $archivo): array {
	static $cache = array();
	if (!isset($cache[$archivo])) {
		$md = ($archivo !== '' && is_file($archivo)) ? file_get_contents($archivo) : '';
		$cache[$archivo] = asisAyudaSecciones($md === false ? '' : $md);
	}
	return $cache[$archivo];
}

// indice para el prompt: "- Titulo (sub1; sub2)" por linea
function asisAyudaIndice(array $ayuda): string {
	$l = array();
	foreach ($ayuda as $t => $v) { $l[] = '- ' . $t . ($v['sub'] ? ' (' . implode('; ', $v['sub']) . ')' : ''); }
	return implode("\n", $l);
}

function asisAyudaNorm(string $t): string {
	$t = strtr(mb_strtolower(trim($t), 'UTF-8'), array('á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n'));
	return trim(preg_replace('/[^a-z0-9]+/u', ' ', $t));
}

// titulo pedido por la IA -> texto de la seccion. Exacto sin tildes/mayusculas; si no, el unico titulo que lo contiene.
function asisAyudaLeer(array $ayuda, string $titulo): string {
	$q = asisAyudaNorm($titulo);
	if ($q === '') { throw new AsisError('Falta el título.'); }
	$parecidos = array();
	foreach ($ayuda as $t => $v) {
		$n = asisAyudaNorm($t);
		if ($n === $q) { $parecidos = array($t); break; }
		if (strpos($n, $q) !== false || strpos($q, $n) !== false) { $parecidos[] = $t; }
	}
	if (count($parecidos) !== 1) {
		throw new AsisError($parecidos ? 'Hay varias secciones con ese título: ' . implode(' | ', $parecidos) . '. Usa una exacta.'
			: 'No hay una sección con ese título. Usa un título exacto del índice.');
	}
	$texto = $ayuda[$parecidos[0]]['texto'];
	return mb_strlen($texto, 'UTF-8') > ASIS_AYUDA_MAX ? mb_substr($texto, 0, ASIS_AYUDA_MAX, 'UTF-8') . "\n[...sección recortada]" : $texto;
}
