<?php
// Asistente IA - accion metodos_pago_y_precios: Configuraciones > TIPOS DE CONSUMO (parte de abajo).
// operacion 'metodos_pago': casillas de metodos de pago aceptados (updateMetodoPagoAceptado -> log_004.php op 1101:
// sede.metodo_pago_aceptados char(50) "1,3,5," con coma final). Catalogo global: tipo_pago sin APLICACION (op 11).
// operacion 'tipo_precio': titulo y casilla Visible de x-edit-tipo-precio (log_componentes.php op 24 lista idsede +
// estado = 0; op 2401 guarda sin revisar la sede: aqui si). La primera fila (menor idtipo_precio de la sede) no se edita.
// Contrato: plan del asistente, "Contrato de una accion". El POS lee la sede de la copia del login: refrescar 'sistema'.

// catalogo (orden de la pantalla) con 'aceptado'. Sin nada guardado (NULL o ''), el cobro del POS
// (x-comp-find-tipo-pago-option) muestra los de tipo_pago.visible = '0': esos son los aceptados de hecho.
$asisMpLista = function ($bd, array $s) {
	asisQ($bd, 'SELECT metodo_pago_aceptados FROM sede WHERE idsede = ? AND idorg = ?', array((int)$s['idsede'], (int)$s['idorg']));
	$guardado = trim((string)$bd->fetchColumn());
	$ids = array_flip(array_filter(array_map('intval', explode(',', $guardado))));
	asisQ($bd, "SELECT idtipo_pago, descripcion, visible FROM tipo_pago WHERE UPPER(descripcion) != 'APLICACION' ORDER BY idtipo_pago");
	return array_map(function ($f) use ($guardado, $ids) {
		$id = (int)$f['idtipo_pago'];
		return array('idtipo_pago' => $id, 'descripcion' => $f['descripcion'],
			'aceptado' => $guardado === '' ? (string)$f['visible'] !== '1' : isset($ids[$id]));
	}, $bd->fetchAll());
};

$asisMpEnteros = function ($v): ?array {
	$r = array();
	foreach (is_array($v) ? $v : array($v) as $x) {
		if (is_int($x) && $x > 0 && $x < 1e9) { $r[$x] = $x; }
		elseif (is_string($x) && preg_match('/^\s*\d{1,9}\s*$/', $x) && (int)$x > 0) { $r[(int)$x] = (int)$x; }
		else { return null; }
	}
	return array_values($r);
};

$asisTpLista = function ($bd, array $s) {
	asisQ($bd, "SELECT idtipo_precio, titulo, visible FROM tipo_precio WHERE idsede = ? AND estado = '0' ORDER BY idtipo_precio", array((int)$s['idsede']));
	return $bd->fetchAll();
};

$armarMetodos = function ($bd, array $s, array $datos) use ($asisMpLista, $asisMpEnteros) {
	$err = function ($m) { return array('errores' => array($m)); };
	foreach (array('agregar', 'quitar') as $k) {
		if (isset($datos[$k]) && is_array($datos[$k]) && count($datos[$k]) > 50) { return $err('Son demasiados métodos de pago.'); }
	}
	$agregar = $asisMpEnteros(isset($datos['agregar']) ? $datos['agregar'] : array());
	$quitar = $asisMpEnteros(isset($datos['quitar']) ? $datos['quitar'] : array());
	if ($agregar === null || $quitar === null) { return $err('No conozco ese método de pago. Usa listar_metodos_pago.'); }
	if (!$agregar && !$quitar) { return $err('¿Qué método de pago quieres agregar o quitar? Usa listar_metodos_pago.'); }
	if (array_intersect($agregar, $quitar)) { return $err('Un mismo método de pago no se puede agregar y quitar a la vez.'); }
	$lista = $asisMpLista($bd, $s);
	$porId = array();
	foreach ($lista as $m) { $porId[$m['idtipo_pago']] = $m; }
	foreach (array_merge($agregar, $quitar) as $id) {
		if (!isset($porId[$id])) { return $err('No conozco ese método de pago. Usa listar_metodos_pago.'); }
	}
	$antes = array(); $despues = array(); $ids = '';
	foreach ($lista as $m) {
		$id = $m['idtipo_pago'];
		$queda = in_array($id, $agregar, true) ? true : (in_array($id, $quitar, true) ? false : $m['aceptado']);
		if ($m['aceptado']) { $antes[] = $m['descripcion']; }
		if ($queda) { $despues[] = $m['descripcion']; $ids .= $id . ','; }
	}
	if ($antes === $despues) { return $err('Eso ya está así. No hay nada que cambiar.'); }
	if (!$despues) { return $err('Debe quedar al menos un método de pago aceptado.'); }
	if (strlen($ids) > 50) { return $err('Son demasiados métodos de pago.'); } // sede.metodo_pago_aceptados es char(50)
	return array(
		'datos' => array('operacion' => 'metodos_pago', 'agregar' => $agregar, 'quitar' => $quitar),
		'plan' => array('ids' => $ids),
		'vista_previa' => array('titulo' => 'Cambiar métodos de pago aceptados',
			'filas' => array(array('Antes', $antes ? implode(', ', $antes) : '(ninguno)'), array('Después', implode(', ', $despues))),
			'avisos' => array('Al cobrar solo salen los métodos aceptados.'), 'campos' => (object)array())
	);
};

$armarPrecio = function ($bd, array $s, array $datos) use ($asisTpLista) {
	$err = function ($m) { return array('errores' => array($m)); };
	$id = isset($datos['idtipo_precio']) ? $datos['idtipo_precio'] : null;
	$id = ((is_int($id) && $id < 1e9) || (is_string($id) && preg_match('/^\s*\d{1,9}\s*$/', $id))) ? (int)$id : 0;
	$lista = $asisTpLista($bd, $s);
	$tp = null;
	foreach ($lista as $i => $f) { if ((int)$f['idtipo_precio'] === $id) { $tp = $f; $primero = $i === 0; } }
	if ($tp === null) { return $err('No encontré ese tipo de precio en tu local. Usa listar_tipos_precio.'); }
	if ($primero) { return $err('El primer tipo de precio no se puede cambiar.'); }
	$titulo = trim((string)$tp['titulo']); $visible = (string)$tp['visible'] === '1' ? '1' : '0';
	$norm = array('operacion' => 'tipo_precio', 'idtipo_precio' => $id);
	if (array_key_exists('nombre', $datos) && $datos['nombre'] !== null) {
		$t = is_string($datos['nombre']) ? mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $datos['nombre'])), 'UTF-8') : '';
		if (asisTextoSeguro($t) === null) { return $err('Nombre del tipo de precio: sin los signos < > " `.'); }
		if (mb_strlen($t, 'UTF-8') < 2) { return $err('El nombre debe tener al menos 2 letras.'); }
		if (mb_strlen($t, 'UTF-8') > 50) { return $err('El nombre es muy largo (máximo 50 letras).'); }
		$norm['nombre'] = $t;
	}
	if (array_key_exists('visible', $datos) && $datos['visible'] !== null) {
		if (!is_bool($datos['visible'])) { return $err('Visible: sí o no.'); }
		$norm['visible'] = $datos['visible'];
	}
	if (count($norm) === 2) { return $err('¿Qué quieres cambiar del tipo de precio: el nombre o si es visible?'); }
	$nTitulo = isset($norm['nombre']) ? $norm['nombre'] : $titulo;
	$nVisible = isset($norm['visible']) ? ($norm['visible'] ? '1' : '0') : $visible;
	$filas = array();
	if ($nTitulo !== $titulo) { $filas[] = array('Nombre', "$titulo → $nTitulo"); }
	if ($nVisible !== $visible) { $filas[] = array('Visible', ($visible === '1' ? 'Sí' : 'No') . ' → ' . ($nVisible === '1' ? 'Sí' : 'No')); }
	if (!$filas) { return $err('Eso ya está así. No hay nada que cambiar.'); }
	if ($nTitulo === $titulo) { array_unshift($filas, array('Tipo de precio', $titulo)); }
	return array(
		'datos' => $norm,
		'plan' => array('id' => $id, 'titulo' => $nTitulo, 'visible' => $nVisible),
		'vista_previa' => array('titulo' => 'Cambiar tipo de precio', 'filas' => $filas, 'avisos' => array(), 'campos' => (object)array())
	);
};

$armar = function ($bd, array $s, array $datos) use ($armarMetodos, $armarPrecio) {
	$op = isset($datos['operacion']) && is_string($datos['operacion']) ? $datos['operacion'] : '';
	if ($op === 'metodos_pago') { return $armarMetodos($bd, $s, $datos); }
	if ($op === 'tipo_precio') { return $armarPrecio($bd, $s, $datos); }
	return array('errores' => array('¿Quieres cambiar los métodos de pago aceptados o un tipo de precio?'));
};

return array(
	'nombre' => 'metodos_pago_y_precios',
	'descripcion' => 'Configuraciones > TIPOS DE CONSUMO, parte de abajo. operacion "metodos_pago": qué métodos de pago acepta el local '
		. '(efectivo, tarjeta, Yape, Plin...): manda en "agregar" y/o "quitar" los idtipo_pago de listar_metodos_pago; debe quedar al '
		. 'menos uno. operacion "tipo_precio": cambia el nombre y/o si es visible un tipo de precio de los productos; idtipo_precio '
		. 'de listar_tipos_precio. El primero de la lista no se puede cambiar.',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'operacion' => array('type' => 'string', 'enum' => array('metodos_pago', 'tipo_precio')),
			'agregar' => array('type' => 'array', 'items' => array('type' => 'integer'), 'description' => 'metodos_pago: idtipo_pago a aceptar'),
			'quitar' => array('type' => 'array', 'items' => array('type' => 'integer'), 'description' => 'metodos_pago: idtipo_pago a dejar de aceptar'),
			'idtipo_precio' => array('type' => 'integer', 'description' => 'tipo_precio: de listar_tipos_precio'),
			'nombre' => array('type' => 'string', 'description' => 'tipo_precio: nuevo nombre, 2 a 50 letras'),
			'visible' => array('type' => 'boolean', 'description' => 'tipo_precio: si se muestra')
		),
		'required' => array('operacion')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'C1');
	},
	'consultas' => array(
		'listar_metodos_pago' => array(
			'descripcion' => 'Métodos de pago que existen y si este local los acepta.',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) use ($asisMpLista) { return $asisMpLista($bd, $s); }
		),
		'listar_tipos_precio' => array(
			'descripcion' => 'Tipos de precio de los productos de este local (el primero no se puede cambiar).',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) use ($asisTpLista) {
				return array_map(function ($f) {
					return array('idtipo_precio' => (int)$f['idtipo_precio'], 'nombre' => $f['titulo'], 'visible' => (string)$f['visible'] === '1');
				}, $asisTpLista($bd, $s));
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
		if ($datos['operacion'] === 'metodos_pago') {
			asisQ($bd, 'UPDATE sede SET metodo_pago_aceptados = ? WHERE idsede = ? AND idorg = ?', array($p['ids'], (int)$s['idsede'], (int)$s['idorg']));
		} else {
			// tipo_precio no tiene idorg: filtro por sede y activo
			asisQ($bd, "UPDATE tipo_precio SET titulo = ?, visible = ? WHERE idtipo_precio = ? AND idsede = ? AND estado = '0'",
				array($p['titulo'], $p['visible'], $p['id'], (int)$s['idsede']));
		}
		return array('texto' => 'Listo. Recarga la página (F5) para que se aplique.', 'refrescar' => 'sistema');
	}
);
