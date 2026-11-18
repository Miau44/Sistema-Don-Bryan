# Recibos internos y Reporte Diario

## Recibo

- Cada recibo pertenece a una jornada/caja y al usuario autenticado; la sucursal y caja se obtienen de la jornada. El trabajador no envía código, fecha, hora ni sucursal.
- `RECIBO` usa la serie única global de `InternalCodeGenerator`. Código, recibo y movimiento se confirman en una sola transacción de base de datos.
- La clave de idempotencia es única. Reenviar la misma petición devuelve el recibo existente; no crea otro folio ni otro movimiento.
- Venta confirmada crea ingreso; compra confirmada crea egreso por `cancelled_total`, el importe efectivamente recibido/pagado. `CashMovementService` valida saldo disponible, moneda, jornada abierta y responsabilidad. No se calcula el flujo de caja con peso por precio.
- El recibo queda vinculado al movimiento mediante `cash_movement_id` y además por `source_type=receipt` / `source_id`.
- Los recibos confirmados no tienen rutas para editarlos o borrarlos. La anulación con contramovimiento auditado no está disponible aún; se debe incorporar como flujo separado antes de corregir un recibo confirmado.

## Campos y definiciones

Se registran peso total en gramos, precio por gramo, cancelado total y ley porcentual informada por máquina. Peso y precio conservan hasta seis decimales; importes de caja usan `DECIMAL(18,2)` y centavos enteros en los servicios.

No se calcula `PAGO ACU/GR`, `PAGO ACU/DIN`, peso establecido, promedio de ley, inversión, ley establecida ni onzas. Se presentan como pendientes de definición. `PAGO ACU/DIN` sigue sin fórmula confirmada. El PDF del recibo dice expresamente que es un comprobante interno, no factura fiscal.

## Reporte y archivo XLSX

La pantalla y PDF usan `CashReportService`; los recibos se cargan de la relación de la jornada y sus movimientos forman parte del mismo libro de caja. La tabla admite cualquier cantidad de registros y cada código abre el recibo original.

El XLSX se genera en memoria bajo solicitud, nunca sobrescribe un archivo compartido. Reproduce las columnas principales del formato entregado en A–L: código, peso, precio, cancelado, fecha, hora, pagos acumulados, ley, entradas BOB, salidas BOB y saldo. Añade moneda/tipo en columnas adicionales para separar USD y PEN; las columnas BOB quedan vacías para operaciones en otras monedas. Incluye totales por moneda, movimientos manuales, cierre, firmas y los campos inferiores del formato marcados como pendientes cuando no tienen regla aprobada.

Los importes salen como cadenas decimales exactas para evitar redondeos binarios; las celdas no ejecutan cálculos comerciales nuevos. El XLSX no incluye la plantilla privada original como dependencia, por lo que una instalación nueva puede exportar sin copiar documentos de referencia.

La exportación usa PhpSpreadsheet 5.11.0. En desarrollo comprobé `gd`, `zip`, `zlib`, `dom`, `fileinfo`, `mbstring`, `simplexml`, `xml`, `xmlreader` y `xmlwriter`; el hosting compartido debe habilitarlas además de usar el PHP que exige Composer.

## Demostración local realizada

La jornada demo `1` de `sistema_oro_dev` se creó y completó por HTTP local:

1. Apertura ficticia de BOB 10.000.
2. Venta con recibo `INT-RECIBO-G-2026-000001` por BOB 2.000; saldo BOB 12.000.
3. Compra con recibo `INT-RECIBO-G-2026-000002` por BOB 3.000; saldo BOB 9.000.
4. Descarga y lectura del PDF del recibo y del XLSX; el XLSX contiene los dos códigos, importes 2.000,00 / 3.000,00 y saldo 9.000,00.
5. Arqueo BOB 9.000, USD/PEN 0 y cierre confirmado.

El árbol `referencias/` sigue local e ignorado por Git.

## Pruebas ejecutadas

- SQLite: 45 pruebas y 253 aserciones aprobadas.
- MySQL 8.4.3 en `sistema_oro_test`: 45 pruebas y 253 aserciones aprobadas.
- HTTP local con MySQL `sistema_oro_dev`: login, apertura, dos recibos, consulta del reporte, PDF, descarga y lectura del XLSX y cierre ejecutados con registros de demostración persistidos.
