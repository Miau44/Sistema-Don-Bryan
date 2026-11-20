# Compras de oro, caja y arqueo

## Compra y recibo

- La operación nueva es una compra de oro en BOB. Los campos de operación y moneda se fijan también en el backend.
- El subtotal se calcula con multiplicación decimal exacta y redondeo a centavos: peso × precio por gramo. La ley se conserva como dato informativo y no se aplica otra vez.
- Cliente, procedencia, peso, ley y precio se guardan en el recibo; código, fecha, sucursal, responsable, jornada y movimiento de caja se asignan desde el servidor.
- Un anticipo mayor a cero queda bloqueado hasta implementar un pago previo conciliable. El total pagado ahora es subtotal menos anticipo reconocido; hoy el anticipo permitido es cero.
- Confirmación de compra, identificador único, recibo y egreso vinculado se guardan en transacción. Reintentos usan idempotencia; imprimir o abrir el recibo no escribe registros financieros.
- Ventas y registros USD/PEN históricos no se borran. En los reportes aparecen en una sección de auditoría separada y fuera de los acumulados operativos actuales. Los nuevos movimientos manuales también se validan como BOB en el servidor.

## Impresión térmica

La ruta de impresión HTML coloca dos copias del mismo recibo en un único documento: **COPIA CLIENTE** y **COPIA REGISTRO / ARCHIVO**. La hoja usa rollo nominal de 80 mm y contenido de 72 mm; el botón abre el diálogo del navegador para elegir la impresora y el controlador instalado.

Para la ZKTeco ZKP8008, configura papel de 80 mm, márgenes mínimos o cero, escala 100 % y orientación vertical. Haz una prueba física para revisar ancho, densidad, legibilidad y avance del rollo. El navegador y el controlador pueden paginar de forma distinta según Windows y el driver. No se garantiza ni se activa el cortador automático; falta probarlo en la impresora real. No hay envío ESC/POS silencioso ni puente local incluido.

El PDF del recibo sigue disponible como copia documental; la ruta **Imprimir 2 copias · térmica 80 mm** es la salida para el rollo.

## Acumulados y caja

Por jornada, ordenado por fecha de creación e ID, el acumulado por fila suma progresivamente los gramos y el dinero pagado de las compras BOB. Los precios y leyes se muestran como datos, nunca se suman en esos acumulados. El egreso vinculado al recibo forma parte del libro financiero una sola vez.

El saldo disponible se calcula del saldo de apertura más ingresos menos egresos persistidos. La compra que exceda ese saldo se rechaza. La pantalla actualiza el saldo desde el servidor cada 20 segundos y después de cada operación confirmada. Los umbrales del semáforo se configuran al editar cada sucursal; los valores iniciales Bs 100 crítico y Bs 500 bajo son valores demostrativos.

## Apertura

Al abrir, el trabajador declara el efectivo físico en Bs. Cuando existe un cierre previo, su contado se propone como saldo heredado. Una declaración diferente se conserva como saldo real de apertura y requiere justificación; se registra el importe heredado y la diferencia sin editar el cierre previo. Para primeras aperturas no se aplica el saldo demo antiguo. Los valores demo históricos de la tabla de saldos iniciales se conservan, pero ya no se usan al abrir jornadas.

## Traslados entre sucursales

Cada sucursal declara la dirección, importe y una referencia acordada. Las declaraciones por sí solas no cambian la caja. El sistema empareja declaraciones opuestas con la misma referencia, importe y sucursales contraparte. Gerencia puede confirmar la pareja únicamente cuando ambas jornadas siguen abiertas: la salida de origen y el ingreso destino se insertan en una transacción y quedan auditados. Sin pareja o autorización, no se crea ni quita efectivo.

## Arqueo y cierre

El cierre suma cantidades enteras de billetes Bs 10, 20, 50, 100 y 200, y monedas Bs 0,50, 1, 2 y 5. El total calculado es la única cifra contada enviada al servicio; se persisten denominaciones, teórico, contado y diferencia. No se solicita una fotografía nueva. Los nombres, CI y espacios de firma de entrega/recepción y sello se incluyen en el cierre y las exportaciones.

## Migración y verificación

Los cambios de esquema están en migraciones aditivas para datos de recibos, apertura, arqueo, umbrales y declaraciones de traslado. Las dos migraciones se aplicaron a `sistema_oro_dev` y se comprobó que los conteos de usuarios, jornadas, recibos y movimientos no cambiaron. Usa `migrate`, nunca `migrate:fresh`, en cada entorno.

Históricos de ventas y USD/PEN se consultan en la sección **Operaciones históricas fuera de la política actual · solo auditoría** del Reporte Diario y sus exportaciones. Los cierres antiguos conservan sus importes originales.

El corte automático, calidad de impresión, controlador y tamaño de rollo requieren verificación física con la ZKP8008 conectada. El HTML se puede comprobar por HTTP y las dos copias se generan antes de imprimir; eso no demuestra el resultado físico ni el cortador.
