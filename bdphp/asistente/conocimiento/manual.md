# Manual de procesos de Restobar

MANUAL DE PRUEBA: los pasos de abajo son de ejemplo. Reemplaza este archivo con el manual real.

Formato (el asistente depende de esto):
- Un título "##" por proceso, con un nombre claro (lo que la gente buscaría): "## Anular un comprobante", no "## Proceso 14".
- Variantes del mismo proceso como "###" debajo de su "##".
- Pasos numerados, con los nombres de pantallas y botones tal como se ven en el sistema.
- Nada técnico (servidores, base de datos, enlaces internos): el asistente no puede decirlo y esa respuesta se bloquea.
- Todo lo que está antes del primer "##" (este texto) el asistente no lo lee.

## Cierre de caja

1. Entra a Caja.
2. Revisa que no queden mesas abiertas.
3. Toca Cerrar caja.
4. Cuenta el efectivo y escribe el monto.
5. Toca Confirmar. Se imprime el reporte del cierre.

### Si hay diferencia en el efectivo

1. Vuelve a contar el efectivo.
2. Si la diferencia sigue, escribe el motivo en Observaciones antes de confirmar.

## Anular un comprobante

### Boleta

1. Entra a Comprobantes.
2. Busca la boleta por número o fecha.
3. Toca Anular y escribe el motivo.

### Factura

1. Entra a Comprobantes.
2. Busca la factura.
3. Toca Nota de crédito, elige el motivo y confirma.

## Vincular Yape o Plin (confirmar pagos sin llamar al dueño)

Con **WizPay**, cuando un cliente paga con Yape o Plin, el pago aparece confirmado al instante en la computadora de caja. El cajero ya no tiene que llamar al dueño ni confiar en una captura de pantalla, que puede ser falsa. WizPay solo avisa de los pagos recibidos: no mueve dinero.

### ¿Me sirve?

- **Sí**: si los clientes te pagan con Yape o Plin a tu número o escaneando tu QR de Yape o Plin, y esos pagos llegan a la app **Yape** de un celular **Android** (los pagos Plin también llegan a Yape).
- **No**: si cobras con un **POS de tarjetas** (Izipay, Niubiz u otro), aunque el cliente pague con Yape o QR en ese POS. Ahí el pago ya lo confirma el voucher del POS.
- **No**: si el celular que recibe los pagos es **iPhone**.

### Cómo vincularlo

1. En el panel entra a **Vincular Yape - Plin**.
2. El dueño pulsa **Descargar app para el dueño (Android)** e instala **WizPay** en el celular donde le llegan los pagos de Yape.
3. En la app, el dueño crea su cuenta, le da el permiso de **acceso a notificaciones** y copia su **código seguro de vinculación**.
4. En la computadora de caja, en **Vincular Yape - Plin**, pulsa **Abrir receptor (caja)** y escribe ese código.
5. Listo: cada pago Yape o Plin aparece confirmado en el receptor de la caja, con el nombre de quien pagó y el monto.

### Si no llegan los pagos

- El celular del dueño debe tener batería e internet; puede estar bloqueado o en reposo.
- Revisa que WizPay siga con el permiso de **acceso a notificaciones** y que las notificaciones de Yape estén activadas.
- Si el dueño cambia de celular, instala WizPay en el nuevo y entra con su misma cuenta: el negocio se recupera solo.

## Vincular WhatsApp (enviar comprobantes por WhatsApp)

Sirve para enviar boletas, facturas y la encuesta a tus clientes desde el WhatsApp del negocio. Necesitas una computadora con Windows en el local y el celular con el WhatsApp del negocio.

1. En el panel entra a **Vincular Whastapp**.
2. Pulsa **Descargar Aplicacion Mensajeria**. Instálala: clic derecho en el archivo, **Ejecutar como administrador** y **Siguiente** hasta terminar. Al final se abre sola.
3. En la aplicación, **Paso 1: Iniciar Sesion**: escribe el usuario y la clave de cualquier usuario del sistema de este local.
4. **Paso 2: Escanear Codigo QR**: en el celular abre WhatsApp, entra a **Configuración**, **Dispositivos vinculados**, **Vincular un dispositivo** y escanea el QR. El QR cambia cada 20 segundos: escanéalo apenas aparezca.
5. Cuando diga **Conectado**, ya puedes enviar comprobantes por WhatsApp al cobrar (ver "Enviar el comprobante por WhatsApp al cobrar").

### Si no se envían los mensajes

- La computadora donde instalaste la aplicación debe estar encendida y con internet.
- Entra a **Vincular Whastapp**: si la aplicación está funcionando, te lleva directo a ella. Si dice "Servicio de mensajería no disponible", abre **Mensajería WhatsApp** desde el menú Inicio de Windows o reinicia la computadora.
- Si en la aplicación vuelve a salir el QR, escanéalo otra vez (paso 4). Pasa si el celular estuvo muchos días sin internet o si cerraron la sesión desde WhatsApp.

## Cambiar los accesos de un usuario

1. Entra a Usuarios, pestaña Equipo.
2. En la fila de la persona toca Editar.
3. Toca Elegir accesos uno por uno.
4. Marca lo que puede usar y desmarca lo que ya no (por ejemplo Registro de pagos, en OPERATIVIDAD).
5. Toca Guardar usuario.

### Cambiar el rol

1. Entra a Usuarios, pestaña Equipo, y toca Editar en la persona.
2. Elige Colaborador, Administrador, Mozo, Cajero o Repartidor. Cada rol ya trae sus accesos.
3. Toca Guardar usuario.

## Crear un plato nuevo en la carta

1. Entra al menú **Elaborar carta** (pestaña **CARTA ACTUAL**).
2. Busca la sección donde irá el plato (por ejemplo "PLATOS DE FONDO"). Si no existe, pulsa **Agregar Seccion** y escribe su nombre en **SECCION**.
3. En la fila vacía de la sección llena:
   - **ITEM**: nombre del plato.
   - **PRECIO**: precio de venta.
   - **CANTIDAD**: cuántos hay para vender. Pon **ND** si no quieres controlar la cantidad, o **SP** para que la cantidad salga de las porciones de la receta.
4. Pulsa el botón **+** (Agregar Item) al final de la fila.
5. Pulsa **Guardar Cambios** (botón verde). Sale el aviso "Carta guardada correctamente".

Importante: las opciones solo se pueden agregar a un plato ya guardado. Si acabas de crearlo, primero pulsa **Guardar Cambios**.

## Cambiar el precio o la cantidad de un plato

1. Entra al menú **Elaborar carta** (pestaña **CARTA ACTUAL**).
2. Busca el plato en su sección.
3. Toca el **precio** (o la **cantidad**) del plato: se vuelve una casilla para escribir.
4. Escribe el valor nuevo y toca fuera de la casilla.
5. Pulsa **Guardar Cambios** (botón verde). Si no lo pulsas, el cambio no queda guardado.

## Crear un plato con opciones para elegir

Sirve para que, al vender, el mozo o el cliente elija algo: la bebida, el término de la carne, la guarnición, los sabores, etc.

1. En **Elaborar carta**, ubica el plato ya guardado.
2. Pulsa el ícono **Opciones Adicionales** que está al lado de la cantidad del plato (al pasar el mouse muestra ese nombre).
3. Se abre una ventana con el nombre del plato. Entra a la pestaña **OPCIONES**.
4. Arriba verás **Seleccionables o Grupos**. Ahí creas el grupo (ver siguiente sección) y luego le agregas sus opciones.

## Agregar un grupo de opciones a un plato

Un grupo es el título que junta las opciones, por ejemplo "ELIGE TU BEBIDA" o "TÉRMINO DE LA CARNE".

1. En la pestaña **OPCIONES**, escribe el nombre del grupo en el campo **Titulo**.
2. Pulsa el botón redondo **+** de la derecha. El grupo aparece en la lista.
3. Toca el nombre del grupo para entrar a sus opciones y condiciones.
4. Para volver a la lista de grupos, pulsa el botón de la flecha (←) que está junto al nombre del grupo.

Un plato puede tener varios grupos (por ejemplo, uno para la bebida y otro para la guarnición).

### Reusar un grupo que ya existe en otro plato
1. Dentro del grupo, pulsa **Compartir** (abajo a la derecha). Así queda disponible para otros platos.
2. En otro plato, al escribir en **Titulo** aparece la lista de grupos compartidos: elígelo y pulsa **+**.

## Configurar cuántas opciones se eligen y si es obligatorio

Dentro del grupo, en la parte de **Condiciones**:

1. **Cuantos subitem u opciones se pueden seleccionar?**: escribe el número de opciones que se pueden elegir (por ejemplo 1 para "una bebida", 2 para "dos sabores").
2. Marca **Es obligatorio que se seleccione?** si no se debe poder vender el plato sin elegir.
3. Marca **Cantidad seleccionable en las opciones?** si se puede pedir más de una unidad de la misma opción (por ejemplo, 2 de la misma salsa).
4. Marca **Controlabe?** si quieres que estas opciones salgan en el cierre de caja y se puedan usar en promociones.

No hay botón de guardar: cada cambio se guarda solo al escribir o al marcar la casilla.

## Agregar opciones dentro de un grupo

Dentro del grupo usa la fila de arriba de la tabla:

1. En **Enlaze** elige el tipo de opción:
   - **Libre**: una opción simple (por ejemplo "TÉRMINO MEDIO"). Escribe el nombre en **DESCRIPCION**.
   - **Porcion**, **Producto** o **Subreceta**: la opción descuenta de tu almacén. Escribe y elige de la lista que aparece.
   - **Plato de carta**: la opción es otro plato de la carta. Escribe en **BUSCAR PLATO DE LA CARTA** y elígelo; al vender descuenta el stock de ese plato.
2. **STOCK**: solo en opciones **Libre**, cuántas hay disponibles. En los otros tipos queda en ND porque toma el stock de lo enlazado.
3. **CANT**: cuánto descuenta cada vez que se vende la opción (por ejemplo 1). En **Libre** queda fijo en 1.
4. **PRECIO**: lo que se suma al precio del plato. Pon **0** si no cuesta más. Si eliges un producto o subreceta, el precio se llena solo: cámbialo si no quieres cobrar extra.
5. Pulsa el botón verde **+** (o Enter en PRECIO). La opción aparece en la tabla y queda guardada.

## Cambiar o quitar una opción o un grupo

### Cambiar una opción
1. Toca el dato a cambiar en la tabla (**Descripción**, **Stock**, **Cantidad** o **Precio**).
2. Escribe el nuevo valor y toca fuera de la casilla. Se guarda solo.
El tipo de enlace no se puede cambiar: quita la opción y créala de nuevo.

### Quitar una opción
Pulsa el ícono **Anular** al final de la fila de la opción. Se quita al momento, sin pedir confirmación.

### Cambiar el nombre de un grupo
En la lista de grupos pulsa el ícono **Editar** (lápiz), escribe el nuevo nombre y toca fuera. Se guarda solo.

### Quitar un grupo del plato
En la lista de grupos pulsa el ícono **Borrar** de ese grupo. Se quita al momento, sin pedir confirmación.

## Cómo se guardan las opciones de un plato

- En la pestaña **OPCIONES** no hay botón "guardar": todo se guarda solo.
  - El grupo, al pulsar el **+** redondo.
  - Cada opción, al pulsar el **+** verde (o Enter en PRECIO).
  - Las condiciones, al escribir el número o marcar una casilla.
  - Los cambios en la tabla, al tocar fuera de la casilla.
- Al terminar pulsa **Cerrar**.
- El botón **Guardar Cambios** de la carta es para el plato (nombre, precio, cantidad), no para las opciones.

## Elegir el comprobante al cobrar

El comprobante se elige en la misma ventana de cobro, en mesas y en el Punto de Venta.

1. Mesa: abre la mesa y pulsa **F10 | Listo, pagar**. Punto de Venta: pulsa **[F10] Registrar pago**.
2. Arriba aparece **Comprobante a imprimir:** con botones. Toca el que corresponda: **BOLETA**, **FACTURA**, **TICKET** o **NINGUNO**. Solo salen los que tu local tiene configurados.
3. Llena los datos del cliente si hacen falta (ver las secciones de boleta y factura).
4. Pulsa **[F10] Siguente**, elige la forma de pago y escribe el monto.
5. Pulsa **[F10] Listo, registrar pago**. El comprobante se emite y se imprime.

Si necesitas cambiar algo antes de pagar, pulsa **Regresar**.

## Emitir una boleta al cobrar

### Boleta sin datos del cliente (público en general)
1. En **Comprobante a imprimir:** toca **BOLETA**.
2. Deja vacíos los datos del cliente.
3. Pulsa **[F10] Siguente** y luego **[F10] Listo, registrar pago**.

### Boleta con DNI
1. Toca **BOLETA**.
2. En **Cliente DNI o RUC** escribe el DNI y pulsa Enter o la lupa. El sistema busca el nombre y lo completa.
3. Si no lo encuentra, escribe el nombre en **Nombres | Razon Social | Buscar**. Debe tener al menos 5 letras.
4. Sigue con **[F10] Siguente** y **[F10] Listo, registrar pago**.

### Ventas de más de S/ 700
Cuando el total pasa de S/ 700, la boleta pide el nombre del cliente. Sin el nombre, el botón **[F10] Siguente** no se activa.

## Emitir una factura al cobrar

1. En **Comprobante a imprimir:** toca **FACTURA**.
2. En **Cliente DNI o RUC** escribe el RUC de 11 dígitos y pulsa Enter o la lupa.
3. El sistema completa solo la razón social y la dirección. Si el RUC ya estaba registrado, aparece un botón verde para **obtener datos actualizados**.
4. Revisa la **Direccion**.
5. Pulsa **[F10] Siguente** y luego **[F10] Listo, registrar pago**.

Si sale **Nro de RUC no valido**, el número no tiene 11 dígitos. Corrígelo: la factura solo acepta RUC.

### Detallado o por consumo
Al elegir boleta o factura salen dos opciones: **DETALLADO** (lista cada producto) y **POR CONSUMO** (una sola línea). Si eliges **POR CONSUMO**, puedes escribir el texto en **Descripción del comprobante**.

## Enviar el comprobante por WhatsApp al cobrar

1. En la ventana de cobro, escribe el número en **Telefono WhatsApp**. Verás: "Se enviara el comprobante al WhatsApp de este número."
2. Si el cliente ya tenía un número guardado, sale **¿Es este el número correcto del cliente?** Pulsa **Telefono Correcto** para confirmarlo.
3. Si no lo confirmas, el comprobante no se envía por WhatsApp.

## Cobrar sin imprimir el comprobante en papel

En la ventana de cobro hay un botón que muestra **Si Imprimir** o **No Imprimir**. Tócalo para cambiar entre las dos opciones. El comprobante se emite igual; solo cambia si sale en papel. Esta computadora recuerda la opción para los próximos cobros.

## Emitir comprobante de una venta ya cobrada

Sirve cuando se cobró sin comprobante o con ticket y luego el cliente pide boleta o factura.

1. Entra a **Registro de pagos**.
2. Busca la venta y pulsa **Ver**.
3. Pulsa **Emitir Comprobante**.
4. Elige **BOLETA** o **FACTURA**, llena los datos del cliente y pulsa **[F10] Listo, imprimir comprobante**.

Si la venta ya tenía comprobante, el sistema pregunta: "Ya existe un comprobante emitido por esta venta. ¿Que desea hacer?" **Emitir Nuevo** emite otro y deja el anterior. **Emitir y Eliminar Anterior** te lleva primero a anular el anterior (ver la sección de anulación).

## Imprimir de nuevo un comprobante

1. Entra a **Registro de pagos**.
2. Busca la venta y pulsa **Ver**.
3. Pulsa **Reimprimir Comprobante**.

Este botón solo aparece si la venta tiene comprobante y la caja de esa venta aún no se cerró. Si no aparece, abre **CPE Emitidos** y toca el icono PDF de ese comprobante para verlo o imprimirlo.

## Reenviar un comprobante por WhatsApp

### Desde Registro de pagos
1. En la lista, junto al comprobante de la venta, pulsa **Reenviar**.
2. Escribe el **Numero de Telefono** y pulsa **Enviar**.

### Desde CPE Emitidos
1. Toca el icono de WhatsApp del comprobante.
2. Escribe el número y pulsa **Enviar**.

## Ver los comprobantes emitidos

1. Entra a **CPE Emitidos**, pestaña **Comprobantes**.
2. Elige el mes y escribe en **Buscar** (cliente, número, etc.).
3. Cada fila muestra fecha, comprobante, cliente, total y **Estado**.
4. Con los iconos puedes ver el PDF, el XML y la constancia, o enviarlo por WhatsApp.
5. Abajo, **Resumen de comprobantes** muestra la cantidad y el total por tipo.

La pestaña **Resumen de boletas** muestra los envíos diarios de boletas. La pestaña **Notas de Crédito** lista las notas emitidas.

## Qué hacer si un comprobante quedó pendiente

En **CPE Emitidos**, mira la columna **Estado**:

- **Aceptado** (verde): todo bien, no hagas nada.
- **Registrado** (azul): falta confirmar el envío. Si aparece el botón **Reenviar**, púlsalo.
- **Sin Registrar** (amarillo): no se envió, por ejemplo porque se cortó el internet. Pulsa **Registrar**.
- **Anulado** (rojo): si aparece **Comprobar**, púlsalo para revisar si en realidad fue aceptado.

También puedes pulsar **Enviar Resumen de boletas**: envía las boletas del día y los comprobantes pendientes. El sistema hace lo mismo al cerrar caja.

Si sale "No se encontró este comprobante en el facturador. Comuníquese con soporte.", llama a soporte.

## Avisos al emitir

- **No se puede emitir el comprobante** (total negativo): los descuentos superan el valor de la venta. Corrige el pedido. La venta sigue, pero sin comprobante electrónico.
- **Mínimo 5 caracteres.**: el nombre del cliente es muy corto.
- **N de documento no valido.**: el DNI tiene menos de 8 dígitos.

## Entrar a los datos de impresión

1. Abra el menú y entre a **Configuraciones**.
2. En la fila de pestañas, toque **DATOS DE IMPRESION** (si no la ve, deslice las pestañas hacia la derecha).
3. Verá arriba los datos del ticket (impresora, copias, pies de página, logo, formato) y abajo la sección **SUB TOTALES** con **IMPUESTOS**, **SERVICIOS NO FACTURABLES** y **COSTOS ADICIONALES**.

Importante: la parte de arriba se guarda con el botón **Guardar Cambios**. Las tablas de abajo (impuestos, servicios y costos) se guardan solas al momento de hacer el cambio; no usan ese botón.

## Cambiar la impresora y el número de copias del pedido

1. Entre a **Configuraciones > DATOS DE IMPRESION**.
2. En **IP Impresora** escriba la dirección de la impresora ticketera donde salen los pedidos.
3. En **Numero de Copias** escriba cuántas copias se imprimen por pedido.
4. Toque **Guardar Cambios** (botón azul, debajo de la lista de opciones).

Si sale de la pantalla sin tocar **Guardar Cambios**, no se guarda nada de esta parte.

## Probar la impresora (Test Impresion)

1. Llene o revise **IP Impresora** y los demás datos.
2. Toque el botón verde **Test Impresion**.
3. Debe salir un ticket de prueba. Si sale un mensaje de error, revise la dirección de la impresora y que esté encendida y conectada.

La prueba usa lo que está escrito en pantalla en ese momento; para que quede guardado, toque también **Guardar Cambios**.

## Cambiar el pie de página del pedido, comprobante o pre-cuenta

1. Entre a **Configuraciones > DATOS DE IMPRESION**.
2. Escriba el mensaje en la casilla que corresponda:
   - **Pie de pagina**: mensaje al final del pedido o comanda (hasta 200 letras).
   - **Pie de pagina para el comprobante**: mensaje al final de la boleta o factura (hasta 255 letras).
   - **Pie de pagina para el Pre-cuenta**: mensaje al final de la pre-cuenta que se entrega al cliente (hasta 255 letras).
3. Toque **Guardar Cambios**.

## Poner o cambiar el logo del ticket

1. Entre a **Configuraciones > DATOS DE IMPRESION**.
2. Toque la casilla **Logo**. Se abre la ventana para elegir una imagen.
3. Elija la imagen (ancho recomendado: 450 píxeles). Verá una vista previa debajo.
4. Toque **Guardar Cambios** para que el logo se suba y quede guardado.

## Ajustar letra, margen y formato corto del ticket

1. Entre a **Configuraciones > DATOS DE IMPRESION**.
2. Ajuste lo que necesite:
   - **Tamaño de letra**: número de 0 a 3 (tipo de fuente de la ticketera).
   - **Margen Izquierda**: 0 por defecto; aumente para centrar el texto.
   - **Tamaño de fuente en la comanda**: elija Default, Grande o Extra.
3. Toque **Guardar Cambios**.

## Opciones de impresión con casilla "Si"

Marque **Si** en la opción que quiera activar y luego toque **Guardar Cambios**:
- **Comanda muestra subtotales?**: la comanda muestra los subtotales del pedido (recomendado si tiene una sola impresora).
- **La copia en formato corto (Ahorro de papel)?**: la copia de la comanda sale solo con los datos necesarios.
- **Imprimir todo en formato corto (Ahorro de papel)?**: todas las comandas salen cortas.
- **Imprimir Precuentas y comprobantes en formato corto?**: agrupa por producto en pre-cuentas y comprobantes.
- **Imprimir los pedidos delivery completo?**: si tiene varias áreas de producción, el delivery sale completo en todas.
- **Imprimir seleccionables en vertical?**: cada opción del producto sale en su propia línea, no separadas por comas.

Para desactivar, quite la marca y toque **Guardar Cambios**.

## Activar o desactivar el IGV (exonerado de IGV)

1. Entre a **Configuraciones > DATOS DE IMPRESION** y baje hasta **IMPUESTOS**.
2. En la fila del impuesto, la casilla de la columna **Activo** indica si se cobra.
3. Si su negocio está exonerado: quite la marca de **Activo**. No borre ni cambie el porcentaje; el sistema lo usa para otros cálculos.
4. Para volver a cobrarlo: marque otra vez **Activo**.

El cambio se guarda solo al tocar la casilla; no hay que tocar **Guardar Cambios**.

## Cambiar el porcentaje del IGV

1. Entre a **Configuraciones** y toque la pestaña **DATOS DE IMPRESION**. Baje hasta **IMPUESTOS** y toque el número de la columna **Porcentaje**.
2. Se convierte en una casilla editable: escriba el nuevo porcentaje en números (por ejemplo 18 o 10.5).
3. Toque fuera de la casilla. El cambio se guarda al salir de ella.

## Agregar propina o servicio (servicios no facturables)

Sirve para cobros que no son del restaurante, como la propina o servicio del mozo o un donativo. No va en el comprobante.

1. Entre a **Configuraciones** y toque la pestaña **DATOS DE IMPRESION**. Baje hasta **SERVICIOS NO FACTURABLES**.
2. En **Descripcion** escriba el nombre (por ejemplo: SERVICIO).
3. En **porcentaje** escriba el número (por ejemplo 10 para 10% del total de la cuenta).
4. Si quiere que sea opcional, marque **Opcional**. Si no lo marca, se aplica automáticamente.
5. Toque el botón + (rosado). Se guarda al instante y aparece en la lista.

### Propina o servicio opcional
Con **Opcional** marcado, el servicio solo se cobra cuando el usuario lo marca en la cuenta. En la lista se verá como "Opcional"; si no, "Aplica Automaticamente".

## Quitar o cambiar un servicio no facturable

1. Entre a **Configuraciones** y toque la pestaña **DATOS DE IMPRESION**. Baje hasta **SERVICIOS NO FACTURABLES** y toque la **x** al final de la fila.
2. Confirme con **Si, borrar** (o **Cancelar** para no borrarlo).

Estos servicios no se pueden editar. Para cambiar el porcentaje o si es opcional, bórrelo y vuelva a agregarlo con los datos nuevos.

## Agregar un costo adicional (taper, envase, delivery)

1. Entre a **Configuraciones** y toque la pestaña **DATOS DE IMPRESION**. Baje hasta **COSTOS ADICIONALES**.
2. En **Descripcion** escriba el nombre (por ejemplo: TAPER).
3. Elija el tipo de consumo (por ejemplo: Para llevar o Delivery).
4. Elija **POR ITEM** o **POR PEDIDO**.
5. Elija la sección de la carta.
6. En **Importe** escriba el monto (por ejemplo 1.00).
7. Toque el botón + (rosado). Se guarda al instante y queda activo.

### Taper o envase por cada producto (POR ITEM)
Use **POR ITEM** y elija la sección (por ejemplo: Platos de fondo). Se cobra el importe por cada unidad de esa sección pedida en ese tipo de consumo. Si quiere cobrar taper en varias secciones, agregue una fila por sección con la misma descripción.

### Costo fijo de delivery (POR PEDIDO)
Ejemplo: Descripcion: SERVICIO DELIVERY, tipo de consumo: Delivery, **POR PEDIDO**, Importe: 3.00. Se cobra una sola vez por pedido de ese tipo de consumo; la sección elegida no influye.

## Dejar de cobrar un costo adicional

1. Entre a **Configuraciones** y toque la pestaña **DATOS DE IMPRESION**. Baje hasta **COSTOS ADICIONALES**.
2. Quite la marca de la casilla **Activo** de esa fila, o toque la **x** al final de la fila.
3. Las dos hacen lo mismo: deja de cobrarse y, al volver a entrar, ya no sale en la lista. Para cobrarlo otra vez hay que agregarlo de nuevo.

## Cambiar el importe de un costo adicional

1. Entre a **Configuraciones** y toque la pestaña **DATOS DE IMPRESION**. Baje hasta **COSTOS ADICIONALES** y toque el importe de la fila (al lado del lápiz).
2. Escriba el nuevo monto.
3. Toque fuera de la casilla. Se guarda al salir de ella.

Si un costo recién agregado no muestra el lápiz, salga de la pestaña y vuelva a entrar.

## Quitar un costo adicional

1. Entre a **Configuraciones** y toque la pestaña **DATOS DE IMPRESION**. Baje hasta **COSTOS ADICIONALES** y toque la **x** al final de la fila.
2. La fila desaparece y queda borrada. En algunos casos (costos recién agregados) primero pide confirmar con **Si, borrar**.

## Hacer un inventario (conteo físico del almacén)

Sirve para comparar lo que hay de verdad con lo que dice el sistema y dejar el stock igual a lo contado.

1. Entra a **Inventario** y pulsa **Nuevo conteo**.
2. En **Alcance** elige el almacén (o **PORCIONES (cocina)** para contar porciones). Si quieres contar solo una parte, elige la **Familia**.
3. Deja marcado **Conteo ciego** para que quien cuenta no vea el stock del sistema, y pulsa **Crear conteo**.
4. Pulsa **Contar**. Escribe la cantidad que hay de cada producto y pasa a la siguiente fila con **Enter**: cada fila se guarda sola. Si no hay nada de un producto, escribe 0; lo que dejes vacío no se ajusta.
5. Al terminar pulsa **Cerrar conteo**. Después ya no se puede editar.
6. Un administrador entra a **Revisar / Aprobar**, revisa las diferencias, desmarca **Aplicar** en las que no quiera ajustar y pulsa **Aprobar y aplicar ajustes**. El stock queda igual a lo contado y el ajuste queda en el kardex; no se deshace.

### Consejos

- Cuenta cuando haya poco movimiento y cierra apenas termines: lo que se venda entre contar y cerrar sale como sobrante.
- Pueden contar varias personas a la vez: cada una filtra su **Seccion**.
- Solo puede haber un conteo abierto por almacén. Si quedó uno a medias, termínalo o pulsa **Anular**.
- Se cuenta en la unidad del producto (KG, UND...), la que sale en la columna **Und.**

## Recibir productos que envió otro local (Recibir Distribucion)

Cuando otro local te envía productos, no suman a tu stock hasta que los recibes.

1. Entra a **Recibir Distribucion**.
2. Abre el envío que llegó y elige el almacén donde entran los productos.
3. Recibe cada producto. Si el producto no existe en tu local, se crea solo.

## Centro Logístico (compras y reparto entre locales)

Para empresas con varios locales: una sede hace de central, compra, guarda y reparte; las demás sedes le piden y confirman lo que reciben. Con un solo local sirve para compras, proveedores, mermas y vencimientos.

1. Entra a **Centro Logístico** (menú Logística).
2. La primera vez, el administrador lo configura desde la sede central con **Configurar**.

### Si no aparece Centro Logístico

- Pide al administrador la casilla **Centro Logístico** en **Usuarios** › **Accesos**, y vuelve a entrar al sistema.
- Con esa casilla, el asistente también explica cada pantalla del Centro Logístico y responde datos (stock por sede, pedidos por atender, qué está por vencer).
