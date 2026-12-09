# Actualización de producción: clientes y perfil del personal

Esta revisión añade los datos de perfil del personal y el módulo de clientes. Las migraciones son aditivas y conservan los recibos y movimientos existentes.

## Aplicación en Railway

1. Programa la actualización y confirma que existe un respaldo reciente de la base productiva.
2. Despliega el código de `main` sin cambiar la configuración de base de datos.
3. En la consola del servicio de aplicación, ejecuta `php artisan migrate:status` y revisa las migraciones pendientes:
   - `2026_12_08_000001_add_staff_profile_fields_to_users`
   - `2026_12_08_000002_create_clients_and_link_receipts`
   - `2026_12_09_000001_add_client_profile_references`
   - `2026_12_09_000002_restrict_client_directory_to_admin`
4. Ejecuta `php artisan migrate --force`. Laravel aplicará solo las migraciones pendientes y respetará el orden.
5. Confirma con `php artisan migrate:status` que las migraciones quedaron aplicadas.

No ejecutes `migrate:fresh`, `db:wipe`, seeders de demostración ni rollbacks en producción. La migración de clientes deja los recibos anteriores sin asociar cuando no existe una identificación inequívoca; no altera sus montos.
