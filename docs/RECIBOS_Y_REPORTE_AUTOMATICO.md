# Compras de oro, caja y arqueo

## Compra y recibo

- La operación nueva es una compra de oro en BOB. Los campos de operación y moneda se fijan también en el backend.
- El subtotal se calcula con multiplicación decimal exacta y redondeo a centavos: peso × precio por gramo. La ley se conserva como dato informativo y no se aplica otra vez.
- Cliente, procedencia, peso, ley y precio se guardan en el recibo; código, fecha, sucursal, responsable, jornada y movimiento de caja se asignan desde el servidor.
- El recibo puede registrarse con pago completo o con un anticipo. Cada pago se guarda en `cash_receipt_payments` y se vincula a un movimiento de egreso, una jornada, un responsable, una fecha y una clave idempotente. `cancelled_total` conserva el total efectivamente pagado; el saldo pendiente es subtotal menos pagos registrados. Los abonos posteriores salen de una jornada abierta de la misma caja.
- Confirmación de compra, identificador único, recibo y egreso vinculado se guardan en transacción. Reintentos usan idempotencia; imprimir o abrir el recibo no escribe registros financieros.
- El sistema opera exclusivamente en BOB. Los reportes y cierres no incluyen monedas extranjeras; las ventas historicas en BOB quedan separadas de las compras del dia.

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

Las migraciones se aplicaron a `sistema_oro_dev`; se preservaron los registros BOB y se retiraron las monedas que dejaron de usarse. Usa `migrate`, nunca `migrate:fresh`, en cada entorno.

Las ventas historicas en BOB se consultan en una seccion separada del acumulado de compras del Reporte Diario y sus exportaciones.

El corte automático, calidad de impresión, controlador y tamaño de rollo requieren verificación física con la ZKP8008 conectada. El HTML se puede comprobar por HTTP y las dos copias se generan antes de imprimir; eso no demuestra el resultado físico ni el cortador.


## Estado de pago y resumen de ley

- El reporte muestra el estado Pendiente, Parcial o Pagado según pagos acumulados frente al subtotal, y el saldo pendiente del recibo.
- La fila de totales calcula el promedio de ley ponderado por gramos: suma de peso por ley dividida entre gramos comprados. Se muestra en la columna Ley.
- El total pagado del día suma movimientos de pago registrados en esa jornada; el acumulado por recibo muestra lo pagado hasta la fecha.

## Diseño de impresión del recibo

- La salida térmica y el PDF usan una composición monocromática tipo recibo: encabezado, fecha y cliente, tabla de peso/ley/precio/subtotal y resumen de subtotal, anticipo, pagos, saldo y estado.
- La impresión térmica conserva las copias cliente y archivo; el código interno continúa en la copia de archivo. El diseño cambia la presentación, no los datos ni los cálculos.
- El peso se presenta con al menos dos decimales y conserva hasta seis. No se muestra una columna de onzas porque el recibo no guarda ese dato ni tiene una conversión aprobada.
