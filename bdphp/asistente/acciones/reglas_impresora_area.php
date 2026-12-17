<?php
// Asistente IA - accion reglas_impresora_area: "Impresora por área de mesas" de Configuraciones > DESPACHO E
// IMPRESORAS (x-configuraciones.html xAgregarReglaImpresoraArea / xQuitarReglaImpresoraArea; carga log_009.php op 5001,
// guarda op 52). area_mesa.reglas_impresora = JSON [{"o": idimpresora en vez de, "d": idimpresora destino}], varchar(1000).
// Aqui valen zonas y locales (la pantalla lista todas las impresoras activas). Contrato: plan del asistente.

require_once __DIR__ . '/../_impresoras.php';

$raErr = function ($m) { return array('errores' => array($m)); };

$armar = function ($bd, array $s, array $datos) use ($raErr) {
	$op = isset($datos['operacion']) && is_string($datos['operacion']) ? $datos['operacion'] : '';
	if (!in_array($op, array('agregar', 'quitar'), true)) { return $raErr('¿Agregar o quitar un cambio de impresora para un área?'); }

	$areas = asisImpAreas($bd, $s);
	if (!$areas) { return $raErr('Tu local no tiene áreas de mesas. Se crean en "Áreas y Mesas".'); }
	$ida = asisImpEntero(isset($datos['idarea_mesa']) ? $datos['idarea_mesa'] : null);
	if ($ida === null || !isset($areas[$ida])) { return $raErr('No encontré esa área en tu local. Usa listar_reglas_impresora_area.'); }
	$area = $areas[$ida];
	$nombres = asisImpNombres($bd, $s);

	$o = asisImpEntero(isset($datos['en_vez_de']) ? $datos['en_vez_de'] : null);
	if ($o === null) { return $raErr('¿En vez de qué impresora? Usa listar_reglas_impresora_area.'); }
	$reglas = $area['reglas'];

	if ($op === 'quitar') {
		$quedan = array_values(array_filter($reglas, function ($r) use ($o) { return $r['o'] !== $o; }));
		if (count($quedan) === count($reglas)) { return $raErr("El área {$area['titulo']} no tiene un cambio para esa impresora. Usa listar_reglas_impresora_area."); }
		$d = null;
		foreach ($reglas as $r) { if ($r['o'] === $o) { $d = $r['d']; } }
		$filas = array(array('Área', $area['titulo']), array('En vez de ' . asisImpNombre($nombres, $o), asisImpNombre($nombres, $d) . ' → se quita'));
		$avisos = array('Las mesas de esa área vuelven a imprimir en ' . asisImpNombre($nombres, $o) . '.');
	} else {
		if (!isset($nombres[$o])) { return $raErr('No encontré esa impresora en tu local. Usa listar_reglas_impresora_area.'); }
		$d = asisImpEntero(isset($datos['imprimir_en']) ? $datos['imprimir_en'] : null);
		if ($d === null || !isset($nombres[$d])) { return $raErr('No encontré la impresora donde imprimir en tu local. Usa listar_reglas_impresora_area.'); }
		if ($o === $d) { return $raErr('Elige dos impresoras distintas.'); }
		foreach ($reglas as $r) {
			if ($r['o'] === $o) {
				if ($r['d'] === $d) { return $raErr('Eso ya está así. No hay nada que cambiar.'); }
				return $raErr("Esa impresora ya tiene un cambio en el área {$area['titulo']} (imprime en " . asisImpNombre($nombres, $r['d']) . '). Quítalo primero.');
			}
		}
		$quedan = array_merge($reglas, array(array('o' => $o, 'd' => $d)));
		$filas = array(array('Área', $area['titulo']), array('En vez de', $nombres[$o]['descripcion']), array('Imprimir en', $nombres[$d]['descripcion']));
		$avisos = array('El POS toma el cambio en unos 5 minutos.', 'Si luego se quita la impresora ' . $nombres[$d]['descripcion'] . ', el cambio se ignora.');
	}
	$json = $quedan ? json_encode($quedan) : '';
	if (strlen($json) > 1000) { return $raErr('Esa área ya tiene demasiados cambios de impresora. Quita alguno primero.'); }
	$norm = array('operacion' => $op, 'idarea_mesa' => $ida, 'en_vez_de' => $o);
	if ($op === 'agregar') { $norm['imprimir_en'] = $d; }
	return array(
		'datos' => $norm,
		'plan' => array('idarea_mesa' => $ida, 'json' => $json),
		'vista_previa' => array('titulo' => $op === 'agregar' ? 'Impresora por área de mesas' : 'Quitar impresora por área de mesas',
			'filas' => $filas, 'avisos' => $avisos, 'campos' => (object)array())
	);
};

return array(
	'nombre' => 'reglas_impresora_area',
	'descripcion' => 'Impresora por área de mesas (Configuraciones > DESPACHO E IMPRESORAS): para las mesas de un área, '
		. 'lo que iría a una impresora sale en otra. Ejemplo: área PISO 2, en vez de BARRA 1, imprimir en BARRA 2. '
		. 'operacion "agregar": idarea_mesa, en_vez_de e imprimir_en (ids de impresora). Una sola regla por impresora "en vez de" en cada área. '
		. 'operacion "quitar": idarea_mesa y en_vez_de. Usa listar_reglas_impresora_area para ver áreas, impresoras y reglas. '
		. 'Las áreas se crean en "Áreas y Mesas"; para llevar y delivery no cambian.',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'operacion' => array('type' => 'string', 'enum' => array('agregar', 'quitar')),
			'idarea_mesa' => array('type' => 'integer', 'description' => 'De listar_reglas_impresora_area'),
			'en_vez_de' => array('type' => 'integer', 'description' => 'Impresora que se reemplaza en esa área'),
			'imprimir_en' => array('type' => 'integer', 'description' => 'agregar: impresora donde sale en esa área')
		),
		'required' => array('operacion', 'idarea_mesa', 'en_vez_de')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'C1');
	},
	'consultas' => array(
		'listar_reglas_impresora_area' => array(
			'descripcion' => 'Áreas de mesas de este local con sus cambios de impresora, y las impresoras que se pueden usar (zonas y locales).',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) {
				$n = asisImpNombres($bd, $s);
				$areas = array();
				foreach (asisImpAreas($bd, $s) as $a) {
					$areas[] = array('idarea_mesa' => $a['idarea_mesa'], 'area' => $a['titulo'], 'reglas' => array_map(function ($r) use ($n) {
						return array('en_vez_de' => $r['o'], 'en_vez_de_nombre' => asisImpNombre($n, $r['o']), 'imprimir_en' => $r['d'], 'imprimir_en_nombre' => asisImpNombre($n, $r['d']));
					}, $a['reglas']));
				}
				$imps = array();
				foreach ($n as $id => $x) { $imps[] = array('idimpresora' => $id, 'descripcion' => $x['descripcion'], 'tipo' => $x['local'] ? 'local' : 'zona'); }
				return array('areas' => $areas, 'impresoras' => $imps);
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
		asisQ($bd, 'UPDATE area_mesa SET reglas_impresora = ? WHERE idarea_mesa = ? AND idsede = ? AND idorg = ? AND estado = 0',
			array($p['json'], $p['idarea_mesa'], (int)$s['idsede'], (int)$s['idorg']));
		return array('texto' => 'Listo. Recarga la página (F5) para que se aplique.', 'refrescar' => 'sistema');
	}
);
