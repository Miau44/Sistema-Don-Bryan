# Verificación de la etapa 1: Reporte Diario y caja

Fecha: 22/11/2026. Zona horaria: `America/La_Paz`. Datos de demostración ficticios.

## Funciones implementadas

| Código | Estado | Evidencia |
|---|---|---|
| T01 | Implementado | Apertura única por caja/fecha; primera apertura marcada `saldo_inicial_demo`; posteriores heredan el efectivo contado del cierre anterior. |
| T04 | Implementado | Libro de ingresos y egresos en BOB, con concepto, referencia, origen opcional de sucursal/persona externa, responsable y clave idempotente; importes `DECIMAL(18,2)` y saldo en centavos enteros. |
| T08 | Implementado | Conteo por moneda, teoría, diferencia contado − teoría y foto opcional en disco privado con autorización al descargar. |
| T09 | Implementado | Cierre transaccional, sin edición/eliminación, diferencia conservada y herencia del conteo a la próxima jornada. |
| T10 | Implementado | El cierre del trabajador completa la jornada de su caja/sucursal; Gerencia lo consulta sin segundo encargado. |
| T11 | Implementado | Pantalla y PDF paginado usan el mismo servicio de reporte; lista de movimientos sin límite fijo y líneas de firma para impresión. Los recibos internos se incorporaron después en `RECIBOS_Y_REPORTE_AUTOMATICO.md`. |
| D05 | Implementado | Saldos por sucursal y caja, exclusivamente en BOB. |
| D06 | Implementado | Consolidado gerencial por moneda, con saldo actual separado del último cierre. |

## Trazabilidad y reglas

- La jornada inicial demo contiene unicamente saldos BOB; el seeder demo esta bloqueado en produccion.
- La nueva jornada toma el efectivo contado de la jornada cerrada anterior y conserva su referencia y diferencia previa.
- Los movimientos se bloquean por jornada dentro de una transacción; el índice único de idempotencia impide duplicados. Las jornadas tienen unicidad por caja y fecha.
- Las escrituras y cierres no tienen rutas de actualización o eliminación. El trabajador opera únicamente su jornada vigente; el administrador tiene consulta global.
- Los importes se validan y calculan en centavos enteros sin usar `float`; las tablas financieras usan `DECIMAL(18,2)`.
- Los recibos de prueba estan identificados como demostracion local. El subtotal sigue calculandose con el peso y precio ingresados; la ley es informativa y el reporte calcula el promedio ponderado por gramos solicitado. Anticipos y abonos se registran como movimientos enlazados.

## Verificación ejecutada

- `php artisan test --no-ansi`: 45 pruebas y 366 aserciones aprobadas en SQLite en memoria (incluye pagos parciales, movimientos y exportaciones).
- `php artisan test` con `DB_CONNECTION=mysql` y `DB_DATABASE=sistema_oro_test`: 45 pruebas y 253 aserciones aprobadas sobre MySQL 8.4.3 en la base de pruebas separada de `sistema_oro_dev`.
- Pint, `composer validate --strict`, Composer audit, `npm run build` y `npm audit --omit=dev`: aprobados; cero avisos de seguridad.
- MySQL de desarrollo recibió la migración aditiva de snapshots y el seeder ficticio. Había cero jornadas antes del cambio; no se ejecutó `migrate:fresh` en `sistema_oro_dev`.
- PDF probado con respuesta `application/pdf`; foto guardada en disco local privado y protegida por autorización.

## URLs de demostración local

- Ingreso: `http://127.0.0.1:8000/ingresar`
- Jornadas y apertura: `http://127.0.0.1:8000/jornadas`
- Reporte: aparece al abrir una jornada; permite registrar movimiento, arqueo y cierre.
- Gerencia: `http://127.0.0.1:8000/gerencia/saldos`
- PDF: botón **Imprimir / PDF** dentro del reporte.

Credenciales ficticias locales: administrador `admin@demo.local`; trabajador de la sucursal 1 `trabajador01@demo.local`; contraseña demo `Demo1234!`.

## Pendientes deliberados

- El recibo interno ya está integrado al libro de caja y al reporte. Clientes/proveedores, saldos comerciales pendientes y flujos completos de compras/ventas siguen fuera del alcance de esta implementación.
- No se implementan transferencias ni conversión entre monedas.
- Las fórmulas de `PAGO ACU/DIN`, peso/ley y precio no están confirmadas y no se calculan.
- La fotografía sigue siendo opcional mientras no se confirme si debe ser obligatoria.

## Ajuste de movimientos de caja: sucursal descriptiva

- El selector de `Registrar movimiento de caja` ofrece solo `Ingreso` y `Egreso`.
- Un ingreso anotado con una sucursal se guarda como ingreso confirmado: afecta el saldo y conserva el importe en la columna INGRESO; el nombre queda en DINERO RECIBIDO DE OTRA SUCURSAL.
- Un egreso anotado con una sucursal se guarda como egreso confirmado: afecta el saldo y conserva el importe en EGRESO; el nombre queda en DINERO ENVIADO A OTRA SUCURSAL.
- La anotacion de sucursal no crea una declaracion pendiente. Las solicitudes de traslado administradas por separado conservan su propio flujo.
- La conciliacion del reporte, Excel y auditoria usa los campos opcionales `received_branch_name` y `sent_branch_name` en el movimiento original.

Criterios aceptados: se rechazan tipos distintos de ingreso/egreso; no se permite llenar ambas sucursales en un mismo movimiento; el nombre recibido solo acompana un ingreso y el nombre enviado solo acompana un egreso; al repetir la clave idempotente no se duplica el importe.


## Ajustes del reporte y movimientos

- La tabla de movimientos inicia con una fila APERTURA que muestra el saldo con el que abrio la jornada.
- Al registrar movimientos, el selector tiene Ingreso y Egreso. Los campos de sucursal se muestran segun el tipo; los ingresos tambien permiten clasificar origen como sucursal, persona externa u otro ingreso.
- El recibo puede recibir pagos parciales con registro separado por pago y movimiento de caja. Cada abono queda ligado a la misma caja, su jornada y su responsable.
- Se generó y renderizó el PDF A3 horizontal con la jornada local; comparado con `reporte_diario_profesional_una_pagina.pdf`, conserva la composición y usa `#176B47` en el encabezado. El caso validado con 2 recibos y 6 movimientos más apertura cabe en una página, con las firmas al pie; se ajustó el espaciado vertical sin reducir la tipografía. La exportación sigue generando el PDF si una jornada más extensa requiere paginar.
