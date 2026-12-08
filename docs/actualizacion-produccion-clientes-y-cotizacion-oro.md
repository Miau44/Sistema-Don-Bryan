# Actualización de producción: clientes y cotización manual del oro

Esta revisión añade los datos de perfil del personal, el módulo de clientes y la valorización de compras basada en una cotización manual. Las migraciones son aditivas y conservan los recibos y movimientos existentes.

## Aplicación en Railway

1. Programa la actualización y confirma que existe un respaldo reciente de la base productiva.
2. Despliega el código de `main` sin cambiar la configuración de base de datos.
3. En la consola del servicio de aplicación, ejecuta `php artisan migrate:status` y revisa las migraciones pendientes. Esta revisión puede añadir:
   - `2026_12_08_000001_add_staff_profile_fields_to_users`
   - `2026_12_08_000002_create_clients_and_link_receipts`
   - `2026_12_08_000003_add_manual_gold_quote_snapshots`
4. Ejecuta `php artisan migrate --force`. Laravel aplicará solo las migraciones pendientes y respetará el orden.
5. Confirma con `php artisan migrate:status` que las migraciones quedaron aplicadas.

No ejecutes `migrate:fresh`, `db:wipe`, seeders de demostración ni rollbacks en producción. La migración de clientes deja los recibos anteriores sin asociar cuando no existe una identificación inequívoca; no altera sus montos.

## Cotización manual inicial

La migración crea `gold_pricing_settings` con precio de onza y tipo de cambio vacíos y descuento de 0 %. No se carga una cotización externa ni se inventan valores. En la primera compra, introduce manualmente la onza y el tipo de cambio; una persona con el permiso de administración puede marcar la opción para guardar esos datos como valores predeterminados. Cada recibo conserva una copia de la cotización usada.

Antes de operar, verifica en el formulario una ley de 97 con onza USD 3.782,04, cambio 6,96 y descuento 0 %. El sistema debe mostrar Bs 820,91 por gramo y Bs 8.209,14 por 10 gramos. Confirma también que una compra parcial mueva solo el pago inicial y que una compra pendiente no genere un egreso.

Los recibos históricos mantienen sus precios y montos guardados; las columnas nuevas de cotización quedan nulas para las compras anteriores.
