# Verificación de la etapa 1: Reporte Diario y caja

Fecha: 18/11/2026. Zona horaria: `America/La_Paz`. Datos de demostración ficticios.

## Funciones implementadas

| Código | Estado | Evidencia |
|---|---|---|
| T01 | Implementado | Apertura única por caja/fecha; primera apertura marcada `saldo_inicial_demo`; posteriores heredan el efectivo contado del cierre anterior. |
| T04 | Implementado | Movimientos de ingreso/egreso con moneda, concepto, referencia, responsable y clave idempotente; importe `DECIMAL(18,2)` y saldo en centavos enteros. |
| T08 | Implementado | Conteo por moneda, teoría, diferencia contado − teoría y foto opcional en disco privado con autorización al descargar. |
| T09 | Implementado | Cierre transaccional, sin edición/eliminación, diferencia conservada y herencia del conteo a la próxima jornada. |
| T10 | Implementado | El cierre del trabajador completa la jornada de su caja/sucursal; Gerencia lo consulta sin segundo encargado. |
| T11 | Implementado | Pantalla y PDF paginado usan el mismo servicio de reporte; lista de movimientos sin límite fijo y líneas de firma para impresión. Los recibos internos se incorporaron después en `RECIBOS_Y_REPORTE_AUTOMATICO.md`. |
| D05 | Implementado | Saldos por sucursal y caja, desglosados por BOB, USD y PEN. |
| D06 | Implementado | Consolidado gerencial por moneda, con saldo actual separado del último cierre. |

## Trazabilidad y reglas

- La jornada inicial demo contiene BOB 1.000,00 y USD/PEN 0,00 por caja; el origen queda identificado. El seeder demo está bloqueado en producción.
- La nueva jornada toma el efectivo contado de la jornada cerrada anterior y conserva su referencia y diferencia previa.
- Los movimientos se bloquean por jornada dentro de una transacción; el índice único de idempotencia impide duplicados. Las jornadas tienen unicidad por caja y fecha.
- Las escrituras y cierres no tienen rutas de actualización o eliminación. El trabajador opera únicamente su jornada vigente; el administrador tiene consulta global.
- Los importes se validan y calculan en centavos enteros sin usar `float`; las tablas financieras usan `DECIMAL(18,2)`.
- Los recibos de prueba están identificados como demostración local. Peso, ley, precio por gramo y cancelado se guardan como datos ingresados; pagos acumulados y otras fórmulas siguen pendientes. Las transferencias entre sucursales indican disponibilidad futura.

## Verificación ejecutada

- `php artisan test`: 44 pruebas y 247 aserciones aprobadas en SQLite en memoria (incluye pruebas de recibos y exportación).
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
