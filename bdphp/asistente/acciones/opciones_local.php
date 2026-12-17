<?php
// Asistente IA - accion opciones_local: Configuraciones > CONFIGURACIONES DEL LOCAL
// (app/page/x-configuraciones/x-config-sede-opciones/x-config-sede-opciones.html -> log_componentes.php op 2205:
// INSERT ... ON DUPLICATE KEY UPDATE en sede_opciones, PK idsede). Contrato: plan del asistente, "Contrato de una accion".
// Todas las columnas son char. NO toca switch1 ni maqueta_3d. El POS lee sede_opciones de la copia del login (::app3_woDUS).

// nombre para la IA => columna, tipo, etiqueta. tipo: intentos (0-9) | si_no | hora (HH:MM) | personas (enum)
$asisOpcCampos = array(
	'intentos_cierre'                 => array('num_intentos_cierre', 'intentos', 'Número de intentos de cierre'),
	'no_cerrar_con_pendientes'        => array('switch2', 'si_no', 'No permitir cerrar caja con cuentas pendientes'),
	'descontar_stock_al_finalizar'    => array('update_stock_after', 'si_no', 'Descontar stock al finalizar el pedido'),
	'hora_cierre_dia'                 => array('hora_cierre_dia', 'hora', 'Hora de cierre del día'),
	'personas_por_mesa'               => array('mozo_num_personas', 'personas', 'Cantidad de personas por mesa'),
	'avisar_mozo_plato_listo'         => array('mozo_aviso_plato_listo', 'si_no', 'Avisar al mozo cuando su pedido está listo'),
	'confirmar_pedidos_carta_virtual' => array('pwa_requiere_confirmacion', 'si_no', 'Confirmar pedidos de la carta virtual'),
	'cobrar_al_confirmar'             => array('pwa_confirmacion_exige_pago', 'si_no', 'Cobrar al confirmar'),
	'permitir_cortesias'              => array('permite_cortesia', 'si_no', 'Permitir cortesías')
);
$asisOpcPersonas = array('no_pedir' => '0', 'opcional' => '1', 'obligatorio' => '2');
$asisOpcPersonasVer = array('0' => 'No pedir', '1' => 'Opcional', '2' => 'Obligatorio');

// fila actual de la sede; sin fila, los DEFAULT de la tabla (SHOW CREATE TABLE sede_opciones) y 'existe' = false
$asisOpcActual = function ($bd, array $s) {
	asisQ($bd, 'SELECT switch2, num_intentos_cierre, update_stock_after, hora_cierre_dia, mozo_num_personas, mozo_aviso_plato_listo,
			pwa_requiere_confirmacion, pwa_confirmacion_exige_pago, permite_cortesia FROM sede_opciones WHERE idsede = ?', array((int)$s['idsede']));
	$r = $bd->fetchAll();
	if ($r) { return array('existe' => true, 'fila' => array_map(function ($v) { return trim((string)$v); }, $r[0])); }
	return array('existe' => false, 'fila' => array('switch2' => '0', 'num_intentos_cierre' => '3', 'update_stock_after' => '0',
		'hora_cierre_dia' => '0', 'mozo_num_personas' => '1', 'mozo_aviso_plato_listo' => '1', 'pwa_requiere_confirmacion' => '0',
		'pwa_confirmacion_exige_pago' => '0', 'permite_cortesia' => '0'));
};

// la pantalla muestra '0' o vacio como 00:00
$asisOpcHora = function ($v) { $v = trim((string)$v); return ($v === '' || $v === '0') ? '00:00' : $v; };

// valor de la BD -> texto para la persona
$asisOpcVer = function (array $c, $v) use ($asisOpcPersonasVer, $asisOpcHora) {
	if ($c[1] === 'si_no') { return (string)$v === '1' ? 'Sí' : 'No'; }
	if ($c[1] === 'personas') { return isset($asisOpcPersonasVer[(string)$v]) ? $asisOpcPersonasVer[(string)$v] : 'Opcional'; }
	if ($c[1] === 'hora') { return $asisOpcHora($v); }
	return (string)$v;
};

// valor de la IA -> char para la columna, o null si no vale
$asisOpcValor = function (array $c, $v) use ($asisOpcPersonas) {
	if ($c[1] === 'intentos') {
		$n = asisNum($v);
		return ($n === null || $n != floor($n) || $n > 9) ? null : (string)(int)$n;
	}
	if ($c[1] === 'hora') {
		if (!is_string($v) || !preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($v), $m)) { return null; }
		return sprintf('%02d:%s', (int)$m[1], $m[2]);
	}
	if ($c[1] === 'personas') {
		$t = is_string($v) ? strtolower(trim($v)) : '';
		return isset($asisOpcPersonas[$t]) ? $asisOpcPersonas[$t] : null;
	}
	$t = is_string($v) ? strtolower(trim($v)) : $v;
	if ($t === true || $t === 1 || $t === 'si' || $t === 'sí' || $t === '1' || $t === 'true') { return '1'; }
	if ($t === false || $t === 0 || $t === 'no' || $t === '0' || $t === 'false') { return '0'; }
	return null;
};

$asisOpcError = array('intentos' => 'un número de 0 a 9.', 'hora' => 'la hora en formato 24 horas, por ejemplo 03:00.',
	'personas' => 'No pedir, Opcional u Obligatorio.', 'si_no' => 'sí o no.');

$armar = function ($bd, array $s, array $datos) use ($asisOpcCampos, $asisOpcPersonas, $asisOpcActual, $asisOpcVer, $asisOpcValor, $asisOpcError, $asisOpcHora) {
	$err = function ($m) { return array('errores' => array($m)); };
	$actual = $asisOpcActual($bd, $s);
	$fila = $actual['fila'];
	$nueva = $fila; $norm = array(); $avisos = array();
	foreach ($asisOpcCampos as $k => $c) {
		if (!array_key_exists($k, $datos) || $datos[$k] === null) { continue; }
		$v = $asisOpcValor($c, $datos[$k]);
		if ($v === null) { return $err("{$c[2]}: {$asisOpcError[$c[1]]}"); }
		$nueva[$c[0]] = $v;
		$norm[$k] = $c[1] === 'si_no' ? $v === '1' : ($c[1] === 'personas' ? array_search($v, $asisOpcPersonas, true) : $v);
	}
	if (!$norm) { return $err('¿Qué opción del local quieres cambiar? Usa ver_opciones_local.'); }
	// como la pantalla: cobrar al confirmar solo vale si se confirman los pedidos de la carta virtual
	if ($nueva['pwa_requiere_confirmacion'] !== '1' && $nueva['pwa_confirmacion_exige_pago'] === '1') {
		if (!empty($norm['cobrar_al_confirmar'])) {
			return $err('Cobrar al confirmar solo se puede si también se confirman los pedidos de la carta virtual.');
		}
		$nueva['pwa_confirmacion_exige_pago'] = '0';
		$avisos[] = 'Cobrar al confirmar queda en No: solo se usa si se confirman los pedidos de la carta virtual.';
	}
	$cambios = array(); $filas = array();
	foreach ($asisOpcCampos as $k => $c) {
		$antes = $c[1] === 'hora' ? $asisOpcHora($fila[$c[0]]) : $fila[$c[0]];
		$despues = $c[1] === 'hora' ? $asisOpcHora($nueva[$c[0]]) : $nueva[$c[0]];
		if ($antes === $despues) { continue; }
		$cambios[$c[0]] = $nueva[$c[0]];
		$filas[] = array($c[2], $asisOpcVer($c, $fila[$c[0]]) . ' → ' . $asisOpcVer($c, $nueva[$c[0]]));
	}
	if (!$cambios) { return $err('Eso ya está así. No hay nada que cambiar.'); }
	$avisos[] = 'Se aplica al recargar la página (F5). En las otras computadoras, cuando vuelvan a iniciar sesión.';
	return array(
		'datos' => $norm,
		'plan' => array('existe' => $actual['existe'], 'fila' => $nueva, 'cambios' => $cambios),
		'vista_previa' => array('titulo' => 'Cambiar configuraciones del local', 'filas' => $filas, 'avisos' => $avisos, 'campos' => (object)array())
	);
};

$esquema = array();
foreach ($asisOpcCampos as $k => $c) {
	if ($c[1] === 'si_no') { $esquema[$k] = array('type' => 'boolean', 'description' => $c[2]); }
	elseif ($c[1] === 'intentos') { $esquema[$k] = array('type' => 'integer', 'description' => "{$c[2]} (0 a 9)"); }
	elseif ($c[1] === 'hora') { $esquema[$k] = array('type' => 'string', 'description' => "{$c[2]} (HH:MM, 24 horas)"); }
	else { $esquema[$k] = array('type' => 'string', 'enum' => array_keys($asisOpcPersonas), 'description' => "{$c[2]} (app del mozo)"); }
}

return array(
	'nombre' => 'opciones_local',
	'descripcion' => 'Cambia Configuraciones > CONFIGURACIONES DEL LOCAL: número de intentos para cerrar caja, no permitir cerrar caja '
		. 'con cuentas pendientes de cobrar, descontar stock al finalizar el pedido (en vez de al elegir el producto), hora de cierre '
		. 'del día para los reportes (si atienden hasta las 3am, 03:00), si el mozo pide cuántas personas hay en la mesa, avisar al '
		. 'mozo cuando su pedido está listo, confirmar los pedidos que llegan del QR de la mesa, cobrar al confirmar esos pedidos '
		. '(solo si se confirman) y permitir cortesías. Manda solo lo que cambia. Usa ver_opciones_local para saber cómo está.',
	'esquema' => array('type' => 'object', 'properties' => $esquema),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'C1');
	},
	'consultas' => array(
		'ver_opciones_local' => array(
			'descripcion' => 'Cómo están hoy las configuraciones de este local.',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) use ($asisOpcCampos, $asisOpcActual, $asisOpcVer) {
				$a = $asisOpcActual($bd, $s);
				$r = array();
				foreach ($asisOpcCampos as $k => $c) { $r[$k] = $asisOpcVer($c, $a['fila'][$c[0]]); }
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
		$p = $r['plan'];
		if (!$p['existe']) { // local sin fila: se crea con los DEFAULT de la tabla mas el cambio (como op 2205)
			$f = $p['fila'];
			asisQ($bd, 'INSERT INTO sede_opciones (idsede, switch2, num_intentos_cierre, update_stock_after, hora_cierre_dia, mozo_num_personas,
					mozo_aviso_plato_listo, pwa_requiere_confirmacion, pwa_confirmacion_exige_pago, permite_cortesia)
				VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
				array((int)$s['idsede'], $f['switch2'], $f['num_intentos_cierre'], $f['update_stock_after'], $f['hora_cierre_dia'],
					$f['mozo_num_personas'], $f['mozo_aviso_plato_listo'], $f['pwa_requiere_confirmacion'], $f['pwa_confirmacion_exige_pago'],
					$f['permite_cortesia']));
		} else {
			// columnas de la lista fija $asisOpcCampos, nunca de la IA
			$set = implode(', ', array_map(function ($col) { return "$col = ?"; }, array_keys($p['cambios'])));
			asisQ($bd, "UPDATE sede_opciones SET $set WHERE idsede = ?", array_merge(array_values($p['cambios']), array((int)$s['idsede'])));
		}
		return array('texto' => 'Listo. Recarga la página (F5) para que se aplique.', 'refrescar' => 'sistema');
	}
);
