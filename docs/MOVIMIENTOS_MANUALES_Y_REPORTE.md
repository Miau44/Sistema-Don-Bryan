# Movimientos manuales y Reporte Diario

## Personal demostrativo

`DemonstrationStaffOfficeSeeder` solo puede ejecutarse en `local`, `testing` o `development`. Configura los cinco trabajadores confirmados y las cuatro oficinas conocidas. Gabriela y Yuli conservan la misma oficina, con cajas distintas. No crea a la sexta persona ni asigna oficinas sin confirmar. La cuenta administrativa existente no se reemplaza y los IDs de usuarios, cajas y movimientos se conservan.

El seeder principal se bloquea en producción. No ejecutes seeders de demostración en datos productivos.

## Registro manual de caja

El formulario acepta Ingreso o Egreso. Los motivos admitidos dependen del tipo. La lista de referencias se consulta de los usuarios trabajadores activos. Al elegir Otro, el nombre queda guardado como texto; para una persona registrada se guarda su ID y el nombre utilizado al momento del movimiento. La referencia técnica de traslados queda separada.

El origen y destino se elige en un menú de sucursales activas que excluye la sucursal de la jornada. El movimiento guarda el ID y una copia del nombre para conservar el texto histórico, aunque luego se renombre la oficina. Un ingreso o egreso manual se persiste en el libro de la jornada que lo registra y afecta únicamente esa caja. Se debe registrar efectivo que ya se recibió o entregó. La idempotencia impide que un doble envío con la misma clave escriba dos veces. Los egresos siguen rechazándose cuando superan el saldo disponible.

Gerencia puede ver un aviso de movimientos manuales entre sucursales que todavía no tienen una contraparte coincidente. El aviso no aprueba ni crea transacciones. Las solicitudes antiguas de traslado siguen visibles y conservan sus estados; al confirmar una pareja antigua, se busca una contraparte manual coincidente para evitar repetir sus efectos en caja.

El antiguo módulo de solicitudes de fondos a Gerencia ya no tiene pantallas ni rutas. Sus tablas, registros y auditoría histórica se conservan. El dinero entregado físicamente por una persona se registra como Ingreso → Persona externa. El pago directo de Gerencia a un recibo pendiente sigue funcionando de forma independiente.

## Reporte y abonos

`CashReportService` es la fuente para pantalla, PDF y XLSX. La tabla de caja contiene estas diez columnas en el mismo orden:

1. Código
2. Fecha y hora
3. Detalle
4. Ingreso
5. Egreso
6. Abonos a compras pendientes
7. Saldo en caja
8. Dinero recibido de otra sucursal
9. Dinero enviado a otra sucursal
10. Observaciones

La columna de abonos se llena únicamente con movimientos `receipt_payment`. El importe aparece también en Egreso porque es una clasificación, pero el saldo se actualiza una sola vez. El pago inicial (`receipt`) no aparece en la columna de abonos. Un pago directo de Gerencia fuera de la caja de una sucursal no crea un movimiento ficticio en el Reporte Diario de caja.

Los pagos posteriores pertenecen a la jornada donde se entregó el dinero. Las jornadas cerradas usan la fecha de corte registrada, sin sumar pagos posteriores a sus egresos históricos.

## Migración y pruebas

La migración `2026_11_26_000003_add_manual_movement_details` agrega motivo, referencia de trabajador y nombre de contraparte como datos opcionales. La migración `2026_11_26_000004_add_counterparty_branch_to_cash_movements` agrega el ID de la sucursal contraparte; el nombre copiado en cada movimiento se conserva. Ninguna elimina ni reescribe movimientos anteriores. No reviertas estas migraciones automáticamente.

Pruebas de lógica en SQLite:

```powershell
php artisan test
```

Pruebas de navegador real con Chromium y una base MySQL temporal:

```powershell
npm.cmd run test:e2e
```

El script de navegador crea una base `sistema_oro_e2e_*` y la elimina al terminar. Requiere un MySQL accesible con las credenciales de prueba de `.env`. Las capturas confirmadas quedan en `storage/app/testing/`.

Para desplegar el cambio de esquema en un entorno persistente, respalda primero la base, publica el código y ejecuta la migración normal (`php artisan migrate --force`). No uses `migrate:fresh`.
