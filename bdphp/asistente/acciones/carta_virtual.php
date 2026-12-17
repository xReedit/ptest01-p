<?php
// Asistente IA - accion carta_virtual: cambia los datos de Configuraciones > CARTA APP (lo que guarda
// x-carta-virtual-config.html -> log_005.php op 902: update sede ... where idsede and estado = 0).
// Contrato: plan del asistente, "Contrato de una accion".
// NO cambia latitude/longitude (op 902 si): cambian el contenido de todos los QR de las mesas; eso, en pantalla.
// SECRETOS: de sede solo se leen estas 4 columnas (nunca SELECT *: tiene tokens y URLs de facturacion).

$cvCampos = array(
	// nombre para la IA => columna, tipo, min, max, etiqueta. texto: max = largo maximo (como el maxlength de la pantalla)
	'mensaje_bienvenida'     => array('pwa_msj_ini', 'texto', 0, 200, 'Mensaje de bienvenida'),
	'minutos_para_finalizar' => array('pwa_time_limit', 'int', 1, 120, 'Minutos para finalizar el pedido'),
	'despacho_min'           => array('pwa_time_min_despacho', 'int', 0, 600, 'Tiempo mínimo de despacho (minutos)'),
	'despacho_max'           => array('pwa_time_max_despacho', 'int', 0, 600, 'Tiempo máximo de despacho (minutos)')
);

$cvActual = function ($bd, array $s) {
	asisQ($bd, 'SELECT pwa_msj_ini, pwa_time_limit, pwa_time_min_despacho, pwa_time_max_despacho FROM sede WHERE idsede = ? AND idorg = ? AND estado = 0',
		array((int)$s['idsede'], (int)$s['idorg']));
	$r = $bd->fetchAll();
	return $r ? $r[0] : null;
};

// valor de la BD -> texto para la persona (los tiempos de despacho pueden estar vacios)
$cvVer = function (array $c, $v) {
	if ($c[1] === 'texto') { return trim((string)$v) === '' ? '(vacío)' : (string)$v; }
	return $v === null ? '(vacío)' : (string)(int)$v;
};

$armar = function ($bd, array $s, array $datos) use ($cvCampos, $cvActual, $cvVer) {
	$err = function ($m) { return array('errores' => array($m)); };
	$actual = $cvActual($bd, $s);
	if ($actual === null) { return $err('No encontré tu local. Vuelve a entrar al sistema.'); }
	$norm = array(); $cambios = array(); $filas = array();
	foreach ($cvCampos as $k => $c) {
		if (!array_key_exists($k, $datos) || $datos[$k] === null) { continue; }
		$v = $datos[$k];
		if ($c[1] === 'int') {
			$n = asisNum($v);
			if ($n === null || $n != floor($n) || $n < $c[2] || $n > $c[3]) { return $err("{$c[4]}: un número de {$c[2]} a {$c[3]}."); }
			$nuevo = (int)$n;
			$antes = $actual[$c[0]] === null ? null : (int)$actual[$c[0]];
		} else {
			if (!is_string($v)) { return $err("{$c[4]}: escribe el texto."); }
			$nuevo = asisTextoSeguro($v, true);
			if ($nuevo === null) { return $err("{$c[4]}: sin los signos < > \" `."); }
			if (mb_strlen($nuevo, 'UTF-8') > $c[3]) { return $err("{$c[4]}: máximo {$c[3]} letras."); }
			$antes = trim((string)$actual[$c[0]]);
		}
		$norm[$k] = $nuevo;
		if ($antes === $nuevo) { continue; }
		$cambios[$c[0]] = $nuevo;
		$filas[] = array($c[4], $cvVer($c, $antes) . ' → ' . $cvVer($c, $nuevo));
	}
	if (!$norm) { return $err('¿Qué dato de la carta app quieres cambiar? Usa ver_carta_virtual.'); }
	if (!$cambios) { return $err('Eso ya está así. No hay nada que cambiar.'); }
	// minimo <= maximo, con el valor guardado del que no viene
	$min = array_key_exists('pwa_time_min_despacho', $cambios) ? $cambios['pwa_time_min_despacho'] : $actual['pwa_time_min_despacho'];
	$max = array_key_exists('pwa_time_max_despacho', $cambios) ? $cambios['pwa_time_max_despacho'] : $actual['pwa_time_max_despacho'];
	if ($min !== null && $max !== null && (int)$min > (int)$max) {
		return $err("El tiempo mínimo de despacho ($min) no puede ser mayor que el máximo ($max).");
	}
	return array(
		'datos' => $norm,
		'plan' => array('cambios' => $cambios),
		'vista_previa' => array('titulo' => 'Cambiar datos de la carta app', 'filas' => $filas,
			'avisos' => array('Se aplica al recargar la página (F5).'), 'campos' => (object)array())
	);
};

$esquema = array();
foreach ($cvCampos as $k => $c) {
	$esquema[$k] = $c[1] === 'int'
		? array('type' => 'integer', 'description' => "{$c[4]} ({$c[2]} a {$c[3]})")
		: array('type' => 'string', 'description' => "{$c[4]} (máximo {$c[3]} letras; vacío lo borra)");
}

return array(
	'nombre' => 'carta_virtual',
	'descripcion' => 'Cambia los datos de la carta virtual del local (Configuraciones > CARTA APP): mensaje de bienvenida, '
		. 'minutos para finalizar el pedido (1 a 120) y tiempos mínimo y máximo de despacho en minutos (0 a 600; el mínimo no puede pasar al máximo). '
		. 'Manda solo los datos que cambian. Usa ver_carta_virtual para saber cómo está ahora. '
		. 'NO cambia la ubicación (latitud y longitud): cambia el contenido de los QR de todas las mesas, se hace en la pantalla CARTA APP. '
		. 'Subir el logo del QR también se hace en la pantalla.',
	'esquema' => array('type' => 'object', 'properties' => $esquema),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'C1');
	},
	'consultas' => array(
		'ver_carta_virtual' => array(
			'descripcion' => 'Cómo están hoy los datos de la carta app de este local.',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) use ($cvCampos, $cvActual, $cvVer) {
				$a = $cvActual($bd, $s);
				if ($a === null) { return array(); }
				$r = array();
				foreach ($cvCampos as $k => $c) { $r[$k] = $cvVer($c, $a[$c[0]]); }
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
		$cambios = $r['plan']['cambios'];
		// columnas de la lista fija $cvCampos, nunca de la IA
		$set = implode(', ', array_map(function ($col) { return "$col = ?"; }, array_keys($cambios)));
		asisQ($bd, "UPDATE sede SET $set WHERE idsede = ? AND idorg = ? AND estado = 0",
			array_merge(array_values($cambios), array((int)$s['idsede'], (int)$s['idorg'])));
		return array('texto' => 'Listo. Recarga la página (F5) para que se aplique.', 'refrescar' => 'sistema');
	}
);
