<?php
// Asistente IA - Centro Logistico (app/logistica/, bdphp/abastecimiento/): SOLO explica y consulta, no escribe.
// Sin validar/ejecutar: _ia.php no ofrece proponer_centro_logistico. Una sola fuente para todo:
//  - logistica_ayuda   -> ayuda_temas() de abastecimiento/_ayuda.php (la misma de la pantalla Ayuda del modulo)
//  - logistica_consultar -> pcorrer() de abastecimiento/_preguntas.php (las mismas 9 consultas de "Pregúntale a la IA",
//    con sus reglas: solo desde la sede central, rol 1 o B15)
// 'abrir' en el resultado = boton bajo la respuesta del chat (#/logistica?ir=<pantalla>, x-logistica.html lo abre).

$lgCargar = function () {
	if (!defined('LOG_SOLO_FUNCIONES')) { define('LOG_SOLO_FUNCIONES', true); }
	$d = __DIR__ . '/../../abastecimiento/';
	require_once $d . '_logistica.php';
	require_once $d . '_preguntas.php';
	require_once $d . '_ayuda.php';
};

// pantalla del modulo -> boton "Abrir: <titulo del tema de ayuda>" (titulo hasta los dos puntos)
$lgAbrir = function (string $ruta) {
	if ($ruta === '') { return array('texto' => 'Abrir el Centro Logístico', 'ruta' => '#/logistica'); }
	foreach (ayuda_temas() as $t) {
		if (in_array($ruta, $t['rutas'], true)) {
			return array('texto' => 'Abrir: ' . trim(explode(':', $t['titulo'])[0]), 'ruta' => '#/logistica?ir=' . $ruta);
		}
	}
	return null;
};

// central | sede | sin_activar | no_participa (mismas reglas que log_requiere_central / log_requiere_sede)
$lgRol = function ($bd, array $s) {
	$org = log_org($bd, (int)$s['idorg']);
	if (!$org) { return 'sin_activar'; }
	if ((int)$org['idsede_central'] === (int)$s['idsede']) { return 'central'; }
	$p = log_filas($bd, 'SELECT 1 FROM log_sede WHERE idsede = ? AND idorg = ? AND activo = 1', array((int)$s['idsede'], (int)$s['idorg']));
	return $p ? 'sede' : 'no_participa';
};

// herramienta de consulta -> pantalla donde se resuelve
$LG_PANTALLA = array('estancados' => 'parado', 'bajo_minimo' => 'minimos', 'por_llegar' => 'ordenes', 'por_vencer' => 'vencimientos', 'pedidos' => 'bandeja');

return array(
	'nombre' => 'centro_logistico',
	'descripcion' => 'Centro Logístico (la sede central compra, guarda y reparte; las sedes le piden y reciben). SOLO explicas y '
		. 'consultas: no puedes pedir, despachar, comprar ni recibir; eso se hace en las pantallas del Centro Logístico. '
		. 'Para "cómo se hace" o "qué es": logistica_ayuda sin tema da los temas y tu_rol; luego léelo con tema y explica en pasos '
		. 'solo lo que dice (tu_rol es para elegir el tema: no lo menciones). Para datos (stock por sede, ventas, compras, parado, bajo mínimo, en camino, por llegar, por vencer, '
		. 'pedidos de las sedes): logistica_consultar; resume la respuesta en pocas líneas y, si trae puedes_ofrecer, ofrece esas '
		. 'preguntas con preguntar. Si devuelve error, dilo tal cual.',
	'esquema' => array('type' => 'object', 'properties' => (object)array()),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'B15');
	},
	'consultas' => array(
		'logistica_ayuda' => array(
			'descripcion' => 'Manual del Centro Logístico. Sin tema: lista de temas y tu_rol (central, sede, sin_activar = la empresa aún no lo activó, '
				. 'no_participa = esta sede no está en la logística). Con tema: el texto, pasos y notas de ese tema.',
			'esquema' => array('type' => 'object', 'properties' => array(
				'tema' => array('type' => 'string', 'description' => 'clave del tema (de la lista)')
			)),
			'fn' => function ($bd, array $s, array $args) use ($lgCargar, $lgAbrir, $lgRol) {
				$lgCargar();
				$rol = $lgRol($bd, $s);
				$tema = isset($args['tema']) && is_string($args['tema']) ? trim($args['tema']) : '';
				if ($tema === '') {
					return array('tu_rol' => $rol, 'temas' => array_map(function ($t) {
						return array('tema' => $t['clave'], 'titulo' => $t['titulo'], 'para' => $t['rol']);
					}, ayuda_temas()));
				}
				foreach (ayuda_temas() as $t) {
					if ($t['clave'] !== $tema) { continue; }
					$r = array('titulo' => $t['titulo'], 'texto' => $t['texto'], 'pasos' => $t['pasos'], 'notas' => $t['notas']);
					// boton solo a una pantalla que este usuario puede usar; sin activar / sin participar: el inicio lo explica
					if (!in_array($rol, array('central', 'sede'), true)) {
						$r['abrir'] = $lgAbrir('');
					} elseif ($t['rutas'] && in_array($t['rol'], array('todos', $rol), true)) {
						$r['abrir'] = $lgAbrir($t['rutas'][0]);
					}
					return $r;
				}
				return array('error' => 'No hay un tema con esa clave. Llama sin tema para ver la lista.');
			}
		),
		'logistica_consultar' => array(
			'descripcion' => 'Datos del Centro Logístico (solo desde la sede central). que: stock (cuánto hay de un producto, en todas las sedes '
				. 'o en una; necesita producto), ventas (cuánto se vendió; necesita producto), compras (qué/cuánto se compró, a qué proveedor), '
				. 'estancados (stock parado en las sedes), bajo_minimo, en_camino (envíos sin confirmar), por_llegar (órdenes de compra pendientes), '
				. 'por_vencer (lotes), pedidos (de las sedes por atender). producto = solo el nombre ("arroz"); sede y proveedor = el nombre como lo '
				. 'escribió; dias = periodo (hoy 1, ayer 2, esta semana 7, este mes = el día de hoy del mes).',
			'esquema' => array('type' => 'object', 'properties' => array(
				'que' => array('type' => 'string', 'enum' => array('stock', 'ventas', 'compras', 'estancados', 'bajo_minimo', 'en_camino', 'por_llegar', 'por_vencer', 'pedidos')),
				'producto' => array('type' => 'string'),
				'sede' => array('type' => 'string'),
				'proveedor' => array('type' => 'string'),
				'dias' => array('type' => 'integer')
			), 'required' => array('que')),
			'fn' => function ($bd, array $s, array $args) use ($lgCargar, $lgAbrir, $LG_PANTALLA) {
				$lgCargar();
				$que = isset($args['que']) && is_string($args['que']) ? $args['que'] : '';
				try {
					$org = log_requiere_central($bd, (int)$s['idorg'], (int)$s['idsede'], (int)$s['idusuario']);
					$r = pcorrer($bd, $org, $que, $args);
				} catch (ErrorUsuario $e) {
					return array('error' => $e->getMessage());
				}
				// ponytail: 30 filas bastan para resumir en el chat; el detalle completo esta en la pantalla
				$out = array('titulo' => $r['titulo'], 'respuesta' => $r['respuesta'], 'columnas' => $r['columnas'],
					'filas' => array_slice($r['filas'], 0, 30), 'total_filas' => count($r['filas']),
					'puedes_ofrecer' => array_column($r['sugerencias'], 'texto'));
				if (isset($LG_PANTALLA[$que])) { $out['abrir'] = $lgAbrir($LG_PANTALLA[$que]); }
				return $out;
			}
		)
	)
);
