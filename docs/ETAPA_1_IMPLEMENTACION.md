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
| T11 | Implementado | Pantalla y PDF paginado usan el mismo servicio de reporte; lista de movimientos sin límite fijo. Las operaciones de compra quedan pendientes de etapa 2. |
| D05 | Implementado | Saldos por sucursal y caja, desglosados por BOB, USD y PEN. |
| D06 | Implementado | Consolidado gerencial por moneda, con saldo actual separado del último cierre. |

## Trazabilidad y reglas

- La jornada inicial demo contiene BOB 1.000,00 y USD/PEN 0,00 por caja; el origen queda identificado. El seeder demo está bloqueado en producción.
- La nueva jornada toma el efectivo contado de la jornada cerrada anterior y conserva su referencia y diferencia previa.
- Los movimientos se bloquean por jornada dentro de una transacción; el índice único de idempotencia impide duplicados. Las jornadas tienen unicidad por caja y fecha.
- Las escrituras y cierres no tienen rutas de actualización o eliminación. El trabajador opera únicamente su jornada vigente; el administrador tiene consulta global.
- Los importes se validan y calculan en centavos enteros sin usar `float`; las tablas financieras usan `DECIMAL(18,2)`.
- No hay compras/ventas ficticias presentadas como reales. Peso, ley, precio por gramo, cancelado y pagos acumulados permanecen pendientes; las transferencias entre sucursales indican disponibilidad futura.

## Verificación ejecutada

- `php artisan test`: 34 pruebas y 166 aserciones aprobadas en SQLite en memoria.
- `php artisan test` con `DB_CONNECTION=mysql` y `DB_DATABASE=sistema_oro_test`: 34 pruebas y 166 aserciones aprobadas sobre MySQL 8.4.3. Esa base de pruebas está separada de `sistema_oro_dev`.
- Pint, `composer validate --strict` (válido con advertencia de versión exacta del paquete PDF), Composer audit, `npm run build` y `npm audit --omit=dev`: aprobados; cero avisos de seguridad.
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

- La tabla de operaciones comerciales se llena cuando exista el módulo de compras de etapa 2; los recibos tendrán integración tipada futura.
- No se implementan transferencias ni conversión entre monedas.
- Las fórmulas de `PAGO ACU/DIN`, peso/ley y precio no están confirmadas y no se calculan.
- La fotografía sigue siendo opcional mientras no se confirme si debe ser obligatoria.
