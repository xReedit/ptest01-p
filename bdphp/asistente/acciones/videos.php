<?php
// Asistente IA - videos de como se usa el sistema (los mismos de la demo, demo.papaya.com.pe/demo/sistema).
// SOLO consulta: la IA elige un tema de la lista y el servidor arma el boton; la IA nunca escribe el enlace
// (asisIaSegura bloquea URLs en el texto). Video nuevo en la demo = una linea aqui.
// ponytail: enlace directo al .mp4 (lo abre cualquier navegador); pagina propia si algun dia se quiere contar vistas.

$VID_BASE = 'https://demo.papaya.com.pe/videos/';
$VID = array( // tema => array(carpeta en la demo, texto del boton)
	'carta' => array('cartas', 'Elaborar la carta'),
	'control_pedidos' => array('pedidos', 'Control de pedidos'),
	'punto_venta' => array('punto-venta', 'Punto de venta'),
	'kds_cocina' => array('cocina', 'KDS - Zona de despacho'),
	'recetas_costos' => array('recetas', 'Recetas y costos'),
	'almacen_productos' => array('almacenes', 'Almacén y productos'),
	'porciones' => array('porciones', 'Porciones'),
	'encuestas' => array('encuestas', 'Encuestas'),
	'indicadores' => array('reportes', 'Indicadores'),
	'cuentas_pagar_cobrar' => array('cuentas', 'Cuentas por pagar o cobrar'),
	'control_asistencia' => array('asistencia', 'Control de asistencia'),
	'app_mesero' => array('app-meseros', 'App del mesero'),
	'app_repartidor' => array('delivery-repartidor', 'App del repartidor'),
	'tracker_delivery' => array('delivery-restaurante', 'Tracker delivery'),
	'mozo_virtual_qr' => array('mesero-virtual', 'Mozo virtual (carta QR)'),
	'chatbot_whatsapp' => array('chatbot', 'ChatBot de WhatsApp'),
	'equipos_necesarios' => array('equipos', 'Qué equipos necesito')
);

return array(
	'nombre' => 'videos',
	'descripcion' => 'Videos cortos de cómo se usa el sistema. Temas: ' . implode(', ', array_keys($VID)) . '. '
		. 'El de carta cubre todo lo de platos, precios, secciones y cantidades de la carta. '
		. 'Cuando pregunten cómo se hace algo de uno de esos temas, ofrece con preguntar las dos formas: hacerlo tú '
		. '(solo si está en tus acciones) o ver un video. Si eligen el video (o lo piden), llama ver_video y responde en una '
		. 'línea que abajo está el botón para verlo; no escribas el enlace. Después de ver_video no preguntes si quiere verlo: el botón ya está.',
	'esquema' => array('type' => 'object', 'properties' => (object)array()),
	'permiso' => function (array $s): bool { return true; },
	'consultas' => array(
		'ver_video' => array(
			'descripcion' => 'Pone bajo tu respuesta el botón que abre el video del tema.',
			'esquema' => array('type' => 'object', 'properties' => array(
				'tema' => array('type' => 'string', 'enum' => array_keys($VID))
			), 'required' => array('tema')),
			'fn' => function ($bd, array $s, array $args) use ($VID, $VID_BASE) {
				$t = isset($args['tema']) && is_string($args['tema']) ? $args['tema'] : '';
				if (!isset($VID[$t])) { throw new AsisError('Ese tema no tiene video.'); }
				return array('ok' => true, 'abrir' => array('texto' => 'Ver video: ' . $VID[$t][1], 'url' => $VID_BASE . $VID[$t][0] . '/generic.mp4'));
			}
		)
	)
);
