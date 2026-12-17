<?php
// Asistente IA - accion datos_impresion: cambia lo de arriba de Configuraciones > DATOS DE IMPRESION (lo que guarda
// el boton Guardar Cambios: app/page/x-configuraciones/x-configuraciones.html xGuardarCambioPrint -> ManejoBD_IUD
// tb=conf_print). Contrato: plan del asistente, "Contrato de una accion".
// ponytail: sin IP de la impresora (el filtro de salida bloquea IPs) ni logo (es subir una imagen): esos, en pantalla.
// El POS lee esta config de la copia que arma al iniciar sesion (::app3_woDUS): refrescar 'sistema' la marca vencida.

$asisImpCampos = array(
	// nombre para la IA => columna, tipo, etiqueta. tipo: int [min, max] | texto max | si_no | letra_comanda
	'num_copias'             => array('num_copias', 'int', 0, 9, 'Copias por pedido'),
	'pie_pagina'             => array('pie_pagina', 'texto', 200, 0, 'Pie de página del pedido'),
	'pie_pagina_comprobante' => array('pie_pagina_comprobante', 'texto', 255, 0, 'Pie de página del comprobante'),
	'pie_pagina_precuenta'   => array('pie_pagina_precuenta', 'texto', 255, 0, 'Pie de página de la pre-cuenta'),
	'tamano_letra'           => array('var_size_font', 'int', 0, 3, 'Tamaño de letra del ticket'),
	'margen_izquierda'       => array('var_margen_iz', 'int', 0, 80, 'Margen izquierdo'),
	'letra_comanda'          => array('var_size_font_tall_comanda', 'letra_comanda', 0, 0, 'Tamaño de fuente en la comanda'),
	'subtotales_en_comanda'  => array('isprint_subtotales_comanda', 'si_no', 0, 0, 'Comanda muestra subtotales'),
	'copia_corta'            => array('isprint_copy_short', 'si_no', 0, 0, 'Copia en formato corto'),
	'todo_corto'             => array('isprint_all_short', 'si_no', 0, 0, 'Todo en formato corto'),
	'comprobante_corto'      => array('isprint_cpe_short', 'si_no', 0, 0, 'Pre-cuentas y comprobantes en formato corto'),
	'delivery_completo'      => array('isprint_all_delivery', 'si_no', 0, 0, 'Delivery completo en todas las áreas'),
	'opciones_en_vertical'   => array('isprint_subitems_vertical', 'si_no', 0, 0, 'Opciones del producto en vertical')
);
$asisLetraComanda = array('default' => 0, 'grande' => 1, 'extra' => 2);

// fila actual de la sede; sin fila, los valores por defecto de la tabla (la crea ejecutar)
$asisImpActual = function ($bd, array $s) use ($asisImpCampos) {
	// columnas que usa esta accion (sin ip_print)
	asisQ($bd, 'SELECT idconf_print, num_copias, pie_pagina, pie_pagina_comprobante, pie_pagina_precuenta, var_size_font, var_margen_iz,
			var_size_font_tall_comanda, isprint_subtotales_comanda, isprint_copy_short, isprint_all_short, isprint_cpe_short,
			isprint_all_delivery, isprint_subitems_vertical
		FROM conf_print WHERE idorg = ? AND idsede = ? AND estado = 0 ORDER BY idconf_print LIMIT 1',
		array((int)$s['idorg'], (int)$s['idsede']));
	$r = $bd->fetchAll();
	if ($r) { return $r[0]; }
	return array('idconf_print' => null, 'num_copias' => 1, 'pie_pagina' => '', 'pie_pagina_comprobante' => '', 'pie_pagina_precuenta' => '',
		'var_size_font' => 0, 'var_margen_iz' => 0, 'var_size_font_tall_comanda' => 0, 'isprint_subtotales_comanda' => 1,
		'isprint_copy_short' => 0, 'isprint_all_short' => 0, 'isprint_cpe_short' => 1, 'isprint_all_delivery' => 0, 'isprint_subitems_vertical' => 0);
};

// valor de la BD -> texto para la persona
$asisImpVer = function (array $c, $v) use ($asisLetraComanda) {
	if ($c[1] === 'si_no') { return (int)$v === 1 ? 'Sí' : 'No'; }
	if ($c[1] === 'letra_comanda') { $k = array_search((int)$v, $asisLetraComanda, true); return $k === false ? 'Default' : ucfirst($k); }
	if ($c[1] === 'texto') { return trim((string)$v) === '' ? '(vacío)' : (string)$v; }
	return (string)(int)$v;
};

$armar = function ($bd, array $s, array $datos) use ($asisImpCampos, $asisLetraComanda, $asisImpActual, $asisImpVer) {
	$err = function ($m) { return array('errores' => array($m)); };
	$actual = $asisImpActual($bd, $s);
	$cambios = array(); $filas = array(); $norm = array();
	foreach ($asisImpCampos as $k => $c) {
		if (!array_key_exists($k, $datos) || $datos[$k] === null) { continue; }
		$v = $datos[$k];
		if ($c[1] === 'int') {
			$n = asisNum($v);
			if ($n === null || $n != floor($n) || $n < $c[2] || $n > $c[3]) { return $err("{$c[4]}: un número de {$c[2]} a {$c[3]}."); }
			$nuevo = (int)$n;
		} elseif ($c[1] === 'texto') {
			if (!is_string($v)) { return $err("{$c[4]}: escribe el texto."); }
			$nuevo = asisTextoSeguro($v, true);
			if ($nuevo === null) { return $err("{$c[4]}: sin los signos < > \" `."); }
			if (mb_strlen($nuevo, 'UTF-8') > $c[2]) { return $err("{$c[4]}: máximo {$c[2]} letras."); }
		} elseif ($c[1] === 'letra_comanda') {
			$t = is_string($v) ? strtolower(trim($v)) : '';
			if (!isset($asisLetraComanda[$t])) { return $err('Tamaño de fuente en la comanda: Default, Grande o Extra.'); }
			$nuevo = $asisLetraComanda[$t];
		} else {
			$t = is_string($v) ? strtolower(trim($v)) : $v;
			if ($t === true || $t === 1 || $t === 'si' || $t === 'sí' || $t === '1' || $t === 'true') { $nuevo = 1; }
			elseif ($t === false || $t === 0 || $t === 'no' || $t === '0' || $t === 'false') { $nuevo = 0; }
			else { return $err("{$c[4]}: sí o no."); }
		}
		$antes = $c[1] === 'texto' ? trim((string)$actual[$c[0]]) : (int)$actual[$c[0]];
		$norm[$k] = $c[1] === 'letra_comanda' ? array_search($nuevo, $asisLetraComanda, true) : ($c[1] === 'si_no' ? $nuevo === 1 : $nuevo);
		if ($antes === $nuevo) { continue; }
		$cambios[$c[0]] = $nuevo;
		$filas[] = array($c[4], $asisImpVer($c, $antes) . ' → ' . $asisImpVer($c, $nuevo));
	}
	if (!$norm) { return $err('¿Qué dato de impresión quieres cambiar? Usa ver_datos_impresion.'); }
	if (!$cambios) { return $err('Eso ya está así. No hay nada que cambiar.'); }
	return array(
		'datos' => $norm,
		'plan' => array('id' => $actual['idconf_print'], 'cambios' => $cambios),
		'vista_previa' => array('titulo' => 'Cambiar datos de impresión', 'filas' => $filas,
			'avisos' => array('Se aplica al recargar la página (F5). En las otras computadoras, cuando vuelvan a iniciar sesión.'),
			'campos' => (object)array())
	);
};

$esquema = array();
foreach ($asisImpCampos as $k => $c) {
	if ($c[1] === 'int') { $esquema[$k] = array('type' => 'integer', 'description' => "{$c[4]} ({$c[2]} a {$c[3]})"); }
	elseif ($c[1] === 'texto') { $esquema[$k] = array('type' => 'string', 'description' => "{$c[4]} (máximo {$c[2]} letras; vacío lo borra)"); }
	elseif ($c[1] === 'letra_comanda') { $esquema[$k] = array('type' => 'string', 'enum' => array_keys($asisLetraComanda), 'description' => $c[4]); }
	else { $esquema[$k] = array('type' => 'boolean', 'description' => $c[4]); }
}

return array(
	'nombre' => 'datos_impresion',
	'descripcion' => 'Cambia los datos de impresión del local (Configuraciones > DATOS DE IMPRESION, lo que se guarda con Guardar Cambios): '
		. 'copias por pedido, pies de página del pedido, comprobante y pre-cuenta, tamaño de letra y margen del ticket, '
		. 'tamaño de fuente de la comanda (default, grande, extra) y las opciones con casilla Si (subtotales en la comanda, '
		. 'formato corto, delivery completo, opciones en vertical). Manda solo los datos que cambian. '
		. 'Usa ver_datos_impresion para saber cómo está ahora (por ejemplo, "letra más grande" en la comanda: si está en default pasa a grande, si está en grande pasa a extra). '
		. 'No cambia la impresora ni el logo.',
	'esquema' => array('type' => 'object', 'properties' => $esquema),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'C1');
	},
	'consultas' => array(
		'ver_datos_impresion' => array(
			'descripcion' => 'Cómo están hoy los datos de impresión de este local.',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) use ($asisImpCampos, $asisImpActual, $asisImpVer) {
				$a = $asisImpActual($bd, $s);
				$r = array();
				foreach ($asisImpCampos as $k => $c) { $r[$k] = $asisImpVer($c, $a[$c[0]]); }
				return $r;
			}
		)
	),
	'validar' => function ($bd, array $s, array $datos) use ($armar) {
		$r = $armar($bd, $s, $datos);
		if (isset($r['errores'])) { return array('errores' => $r['errores']); }
		return array('datos' => $r['datos'], 'vista_previa' => $r['vista_previa']);
	},
	'ejecutar' => function ($bd, array $s, array $datos, array $extra) use ($armar, $asisImpActual) {
		$r = $armar($bd, $s, $datos);
		if (isset($r['errores'])) { throw new AsisError($r['errores'][0]); }
		$p = $r['plan'];
		$o = (int)$s['idorg']; $sd = (int)$s['idsede'];
		$id = $p['id'];
		if ($id === null) { // local sin datos de impresion todavia: se crea como lo haria Guardar Cambios
			$a = array_merge($asisImpActual($bd, $s), $p['cambios']);
			asisQ($bd, 'INSERT INTO conf_print (idorg, idsede, ip_print, num_copias, pie_pagina, pie_pagina_comprobante, pie_pagina_precuenta, logo,
					var_margen_iz, var_size_font, var_size_font_tall_comanda, isprint_subtotales_comanda, isprint_copy_short, isprint_all_short,
					isprint_cpe_short, isprint_all_delivery, isprint_subitems_vertical, estado)
				VALUES (?, ?, \'\', ?, ?, ?, ?, \'\', ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)',
				array($o, $sd, $a['num_copias'], $a['pie_pagina'], $a['pie_pagina_comprobante'], $a['pie_pagina_precuenta'], $a['var_margen_iz'],
					$a['var_size_font'], $a['var_size_font_tall_comanda'], $a['isprint_subtotales_comanda'], $a['isprint_copy_short'],
					$a['isprint_all_short'], $a['isprint_cpe_short'], $a['isprint_all_delivery'], $a['isprint_subitems_vertical']));
		} else {
			// columnas de la lista fija $asisImpCampos, nunca de la IA
			$set = implode(', ', array_map(function ($col) { return "$col = ?"; }, array_keys($p['cambios'])));
			asisQ($bd, "UPDATE conf_print SET $set WHERE idconf_print = ? AND idorg = ? AND idsede = ?",
				array_merge(array_values($p['cambios']), array((int)$id, $o, $sd)));
		}
		return array('texto' => 'Listo. Recarga la página (F5) para que se aplique.', 'refrescar' => 'sistema');
	}
);
