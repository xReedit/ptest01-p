<?php
// Asistente IA: lista de accesos del usuario (casillas de Usuarios) y utilidades. La usan crear_usuario y
// cambiar_accesos_usuario.

if (!defined('ASIS_USUARIO_ACCESOS')) {
	// Copia de la lista de casillas de app/page/x-usuarios.html (dialog_add_us, #acc_us), en el MISMO orden de la
	// pantalla (asi se arma el texto acc/per). class="checkA" -> usuario.acc; class="checkP" (Pe*) -> usuario.per.
	// En la pantalla 'A24' no tiene coma final: aqui se normaliza a A24 (se guarda 'A24,').
	// Si se agrega una casilla en la pantalla, agregarla aqui.
	define('ASIS_USUARIO_ACCESOS', array(
		// OPERATIVIDAD
		'A1' => 'Elaborar carta', 'A2' => 'Realizar Pedidos', 'A3' => 'Caja', 'A4' => 'Control de Mesas',
		'E1' => 'Anfitrión (solo ver mesas, no cobra)', 'A5' => 'Punto de Venta', 'A6' => 'Monitoreo del stock',
		'A7' => 'Registro de pagos', 'A26' => 'Pedidos Registrados', 'A8' => 'KDS - Zona de despacho',
		'A9' => 'Recuperar stock de items borrados', 'A10' => 'Facturador CPE', 'A11' => 'CPE Emitidos',
		'A12' => 'Servidor de Impresion', 'A13' => 'Lanzar Encuesta', 'A14' => 'Indicadores', 'A15' => 'Mozo Virtual',
		'A16' => 'Pagos desde el APP', 'A17' => 'Tracker Delivery', 'A18' => 'Promociones', 'A19' => 'Solicitud Remota',
		'A20' => 'Ticket Entrada', 'A21' => 'Chat Bot', 'A28' => 'Vincular Yape (WizPay)', 'A29' => 'Aplicaciones descargables',
		// LOGISTICA
		'B1' => 'Compras', 'B2' => 'Distribucion', 'B3' => 'Porcionar', 'B4' => 'Recetas y costos',
		'B5' => 'Almacenes y Productos', 'B12' => 'Porciones', 'B6' => 'Entradas y Salidas del almacen', 'B7' => 'Inventario',
		'B8' => 'Clientes', 'B10' => 'Orden de Pedido', 'B11' => 'Produccion', 'B13' => 'Proveedores',
		'B14' => 'Recibir Distribuicion', 'B15' => 'Centro Logístico', 'B16' => 'Logística: aprobar órdenes de compra',
		// CONTABLE
		'D1' => 'Cuentas por pagar / cobrar', 'D2' => 'Gastos fijos', 'D3' => 'Gastos Variables', 'D4' => 'Otros Ingresos',
		'D7' => 'Gestión de Recursos Humanos', 'D8' => 'Control de Asistencia', 'D9' => 'Marcadores de Asistencia',
		'D10' => 'Marcar asistencia a mano (por otro)',
		// ADMINISTRACION
		'C1' => 'Configuraciones del sistema', 'C2' => 'Usuarios', 'C5' => 'Andalitica Modulo Gerencial',
		'C6' => 'Configurar Encuestas', 'E2' => 'Cámaras IA', 'C7' => 'Diseña tu Salón 3D (maqueta de mesas)',
		// OTROS
		'Pe9' => 'App Mesero caja', 'A24' => 'Pedidos Cobrados por Mozos', 'A27' => 'Call Center',
		// PERMISOS
		'Pe1' => 'Eliminar pedidos', 'Pe2' => 'Reimprimir Pedido', 'Pe3' => 'Agregar sin imprimir',
		'Pe4' => 'Cambiar de mesa el pedido', 'Pe5' => 'Asignar descuentos', 'Pe10' => 'Dar cortesías',
		'Pe6' => 'Eliminar Porciones', 'Pe7' => 'Eliminar Productos', 'Pe8' => 'Eliminar Clientes'
	));
}

// 'c5,' / ' pe1 ' -> 'C5' / 'Pe1' (como esta en la lista); null si no esta en la lista
function asisAccesoCodigo($v): ?string {
	$t = strtoupper(str_replace(array(' ', ','), '', (string)$v));
	foreach (array_keys(ASIS_USUARIO_ACCESOS) as $cod) {
		if (strtoupper($cod) === $t) { return $cod; }
	}
	return null;
}
