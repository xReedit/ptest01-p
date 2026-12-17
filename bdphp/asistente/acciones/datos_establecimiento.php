<?php
// Asistente IA - accion datos_establecimiento: Configuraciones > DATOS DEL ESTABLECIMIENTO
// (app/page/x-configuraciones/x-configuraciones.html: xGuardarOrg -> ManejoBD_IUD tb=org; xGuardarSede -> tb=sede).
// Contrato: plan del asistente, "Contrato de una accion".
// operacion 'empresa' cambia la fila org (solo administrador: rol 1); 'local' cambia SOLO la sede de la sesion
// (el legacy deja editar cualquier sede de la org; aqui no). El POS lee estos datos de la copia del login (::app3_woDUS).
// MySQL no estricto: un texto largo se cortaria sin error, por eso los largos se validan aqui.

// nombre para la IA => columna, tipo, largo maximo, etiqueta, mayusculas, obligatorio (no puede quedar vacio)
// tipo: texto | email | emails (varios separados por coma) | mesas (entero 1-999) | ruc (11 digitos) | ruc_empresa (8 u 11)
$asisEstCampos = array(
	'empresa' => array(
		'nombre'    => array('nombre', 'texto', 200, 'Nombre de la empresa', true, true),
		'direccion' => array('direccion', 'texto', 200, 'Dirección de la empresa', true, true),
		'ruc'       => array('ruc', 'ruc_empresa', 20, 'RUC de la empresa', true, true),
		'telefono'  => array('telefono', 'texto', 200, 'Teléfono de la empresa', true, true),
		'email'     => array('email', 'email', 200, 'Email de contacto', false, true)
	),
	'local' => array(
		'nombre'       => array('nombre', 'texto', 255, 'Nombre del local', true, true),
		'direccion'    => array('direccion', 'texto', 255, 'Dirección del local', true, true),
		'ciudad'       => array('ciudad', 'texto', 100, 'Ciudad', true, true),
		'eslogan'      => array('eslogan', 'texto', 80, 'Eslogan', false, false),
		'mesas'        => array('mesas', 'mesas', 4, 'Número de mesas', false, true),
		'telefono'     => array('telefono', 'texto', 30, 'Teléfono del local', false, false),
		'ruc'          => array('ruc_cpe', 'ruc', 12, 'RUC para comprobantes', false, true),
		'razon_social' => array('razonsocial_cpe', 'texto', 255, 'Razón social para comprobantes', true, true),
		'email_cierre' => array('email_cierre', 'emails', 250, 'Emails para el cierre de caja', false, false)
	)
);

// fila actual (solo columnas de la lista fija) de la empresa o del local de la sesion
$asisEstActual = function ($bd, array $s, string $op) {
	if ($op === 'empresa') {
		asisQ($bd, 'SELECT nombre, direccion, ruc, telefono, email FROM org WHERE idorg = ?', array((int)$s['idorg']));
	} else {
		asisQ($bd, 'SELECT nombre, direccion, ciudad, eslogan, mesas, telefono, ruc_cpe, razonsocial_cpe, email_cierre, facturacion_e_activo
			FROM sede WHERE idsede = ? AND idorg = ?', array((int)$s['idsede'], (int)$s['idorg']));
	}
	$r = $bd->fetchAll();
	return $r ? $r[0] : null;
};

// valor nuevo validado (string) o array('error' => ...); $antes = valor guardado hoy
$asisEstValor = function (array $c, $v, string $antes) {
	if (is_int($v) && $c[1] === 'mesas') { $v = (string)$v; }
	if (!is_string($v)) { return array('error' => "{$c[3]}: escribe el dato."); }
	$t = trim(preg_replace('/\s+/u', ' ', $v));
	if (asisTextoSeguro($t) === null) { return array('error' => "{$c[3]}: sin los signos < > \" `."); }
	if ($c[1] === 'ruc_empresa') {
		// vacio solo si hoy ya esta vacio
		if ($t === '' && $antes === '') { return ''; }
		if (!preg_match('/^(\d{8}|\d{11})$/', $t)) { return array('error' => 'El RUC de la empresa debe tener 8 u 11 números.'); }
		return $t;
	}
	if ($t === '' && $c[5]) { return array('error' => "{$c[3]}: no puede quedar vacío."); }
	if ($c[1] === 'mesas') {
		if (!ctype_digit($t) || (int)$t < 1 || (int)$t > 999) { return array('error' => 'Número de mesas: un número de 1 a 999.'); }
		return (string)(int)$t;
	}
	if ($c[1] === 'ruc') {
		if (!preg_match('/^\d{11}$/', $t)) { return array('error' => 'El RUC debe tener 11 números.'); }
		return $t;
	}
	if ($c[1] === 'email') {
		if (filter_var($t, FILTER_VALIDATE_EMAIL) === false) { return array('error' => "{$c[3]}: ese email no es válido."); }
	}
	if ($c[1] === 'emails' && $t !== '') {
		$lista = array_values(array_filter(array_map('trim', explode(',', $t)), function ($x) { return $x !== ''; }));
		foreach ($lista as $e) {
			if (filter_var($e, FILTER_VALIDATE_EMAIL) === false) { return array('error' => "El email $e no es válido."); }
		}
		$t = implode(',', $lista);
	}
	if (mb_strlen($t, 'UTF-8') > $c[2]) { return array('error' => "{$c[3]}: máximo {$c[2]} letras."); }
	return $c[4] ? mb_strtoupper($t, 'UTF-8') : $t;
};

$asisEstVer = function ($v) { return trim((string)$v) === '' ? '(vacío)' : (string)$v; };

$armar = function ($bd, array $s, array $datos) use ($asisEstCampos, $asisEstActual, $asisEstValor, $asisEstVer) {
	$err = function ($m) { return array('errores' => array($m)); };
	$op = isset($datos['operacion']) && is_string($datos['operacion']) ? $datos['operacion'] : '';
	if (!isset($asisEstCampos[$op])) { return $err('¿Quieres cambiar los datos de la empresa o los de este local?'); }
	if ($op === 'empresa' && (int)$s['rol'] !== 1) { return $err('Eso solo lo puede cambiar un administrador.'); }
	$actual = $asisEstActual($bd, $s, $op);
	if ($actual === null) { return $err('No encontré tu local. Vuelve a entrar al sistema.'); }

	$cambios = array(); $filas = array(); $norm = array('operacion' => $op); $avisos = array();
	foreach ($asisEstCampos[$op] as $k => $c) {
		if (!array_key_exists($k, $datos) || $datos[$k] === null) { continue; }
		$antes = trim((string)$actual[$c[0]]);
		$nuevo = $asisEstValor($c, $datos[$k], $antes);
		if (is_array($nuevo)) { return $err($nuevo['error']); }
		$norm[$k] = $nuevo;
		if ($antes === $nuevo) { continue; }
		$cambios[$c[0]] = $nuevo;
		$filas[] = array($c[3], $asisEstVer($antes) . ' → ' . $asisEstVer($nuevo));
		// un email agregado recibe los cierres de caja: si vino de un archivo o texto con trampa, que salte a la vista
		if ($k === 'email_cierre') {
			$nuevos = array_diff(array_map('strtolower', explode(',', $nuevo)), array_map('strtolower', array_map('trim', explode(',', $antes))));
			$nuevos = array_values(array_filter($nuevos));
			if ($nuevos) { $avisos[] = 'OJO: ' . implode(', ', $nuevos) . ' recibirá los cierres de caja (ventas del día). Confirma solo si es de tu negocio.'; }
		}
		if ($k === 'mesas' && (int)$nuevo < (int)$antes) { $avisos[] = 'Las mesas que pasen del nuevo número dejan de verse.'; }
	}
	if (count($norm) === 1) { return $err('¿Qué dato quieres cambiar? Usa ver_datos_establecimiento.'); }
	if (!$cambios) { return $err('Eso ya está así. No hay nada que cambiar.'); }
	if ($op === 'local' && (int)$actual['facturacion_e_activo'] === 1 && (isset($cambios['ruc_cpe']) || isset($cambios['razonsocial_cpe']))) {
		return $err('Con la facturación electrónica activa, el RUC y la razón social se cambian con soporte.');
	}
	if ($op === 'empresa') { array_unshift($avisos, 'Cambia para todos los locales de la empresa.'); }
	if (isset($cambios['ruc_cpe']) || isset($cambios['razonsocial_cpe'])) { $avisos[] = 'Sale en tus boletas y facturas desde ahora.'; }
	return array(
		'datos' => $norm,
		'plan' => array('op' => $op, 'cambios' => $cambios),
		'vista_previa' => array('titulo' => $op === 'empresa' ? 'Cambiar datos de la empresa' : 'Cambiar datos del local',
			'filas' => $filas, 'avisos' => $avisos, 'campos' => (object)array())
	);
};

$esquema = array('operacion' => array('type' => 'string', 'enum' => array('empresa', 'local')));
foreach ($asisEstCampos as $op => $lista) {
	foreach ($lista as $k => $c) {
		$d = isset($esquema[$k]) ? $esquema[$k]['description'] . '; ' : '';
		$esquema[$k] = array('type' => $c[1] === 'mesas' ? array('integer', 'string') : 'string',
			'description' => $d . "{$op}: {$c[3]}" . ($c[1] === 'mesas' ? ' (1 a 999)' : " (máximo {$c[2]})"));
	}
}

return array(
	'nombre' => 'datos_establecimiento',
	'descripcion' => 'Cambia los datos de Configuraciones > DATOS DEL ESTABLECIMIENTO. operacion "empresa": nombre, dirección, RUC, '
		. 'teléfono y email de la empresa (vale para todos sus locales; solo un administrador). operacion "local": los datos de '
		. 'ESTE local: nombre, dirección, ciudad, eslogan, número de mesas, teléfono, RUC y razón social que salen en boletas '
		. 'y facturas, y los emails donde llega el cierre de caja (varios separados por coma). Manda solo los datos que cambian. '
		. 'Usa ver_datos_establecimiento para saber cómo están. No cambia otros locales ni la facturación electrónica.',
	'esquema' => array('type' => 'object', 'properties' => $esquema, 'required' => array('operacion')),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'C1');
	},
	'consultas' => array(
		'ver_datos_establecimiento' => array(
			'descripcion' => 'Cómo están hoy los datos de la empresa y de este local (sin datos de facturación electrónica).',
			'esquema' => array('type' => 'object', 'properties' => (object)array()),
			'fn' => function ($bd, array $s, array $args) use ($asisEstCampos, $asisEstActual) {
				$r = array();
				foreach ($asisEstCampos as $op => $lista) {
					$a = $asisEstActual($bd, $s, $op);
					$r[$op] = array();
					foreach ($lista as $k => $c) { $r[$op][$k] = $a === null ? '' : trim((string)$a[$c[0]]); }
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
		$p = $r['plan'];
		// columnas de la lista fija $asisEstCampos, nunca de la IA
		$set = implode(', ', array_map(function ($col) { return "$col = ?"; }, array_keys($p['cambios'])));
		$valores = array_values($p['cambios']);
		if ($p['op'] === 'empresa') {
			asisQ($bd, "UPDATE org SET $set WHERE idorg = ?", array_merge($valores, array((int)$s['idorg'])));
		} else {
			asisQ($bd, "UPDATE sede SET $set WHERE idsede = ? AND idorg = ?", array_merge($valores, array((int)$s['idsede'], (int)$s['idorg'])));
		}
		return array('texto' => 'Listo. Recarga la página (F5) para que se aplique.', 'refrescar' => 'sistema');
	}
);
