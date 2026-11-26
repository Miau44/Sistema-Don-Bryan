# Sistema Don Bryan

Aplicación interna en español construida con Laravel 13, PHP 8.3+, Livewire 4, Blade, Tailwind CSS 4, Vite y MySQL 8.4/MariaDB. La zona horaria operativa es `America/La_Paz`.

El sistema registra compras de oro en bolivianos, caja y jornadas por trabajador, arqueo por denominación y traslados manuales de efectivo en la caja que los registra. Las declaraciones históricas de traslados conservan su conciliación administrativa. Los recibos son documentos internos, no facturas fiscales.

## Instalación nueva en Windows con Laragon

Instala Git for Windows, Laragon con PHP 8.3 y MySQL 8.4/MariaDB, Composer 2 y Node.js LTS. En Laragon selecciona PHP 8.3 desde **Menu > PHP > Version** e inicia MySQL.

Abre Laragon Terminal o PowerShell y clona el repositorio privado con tu acceso de GitHub:

```powershell
git clone https://github.com/Miau44/Sistema-Don-Bryan.git
Set-Location Sistema-Don-Bryan
composer install
npm.cmd ci
Copy-Item .env.example .env
```

En Laragon abre HeidiSQL y crea una base local vacía llamada `sistema_oro_demo`, con cotejamiento `utf8mb4_unicode_ci`. Edita `.env` con la base, usuario y contraseña de MySQL configurados en esa computadora; conserva esos datos en `.env` local y no los publiques. Define al menos:

```dotenv
APP_NAME="Sistema Don Bryan"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
APP_TIMEZONE=America/La_Paz
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sistema_oro_demo
DB_USERNAME=USUARIO_LOCAL_DE_MYSQL
DB_PASSWORD=CONTRASENA_LOCAL_DE_MYSQL
```

Genera una clave y prepara el esquema y los usuarios de demostración. Carga los datos ficticios del propietario con el seeder opcional:

```powershell
php artisan key:generate
php artisan migrate --seed
npm.cmd run build
php artisan db:seed --class='Database\Seeders\OwnerDemonstrationSeeder'
php artisan serve
```

Abre <http://127.0.0.1:8000/ingresar>. En desarrollo, las cuentas ficticias usan `Demo1234!`: gerencia `admin@demo.local` y cinco trabajadores confirmados en `trabajador01@demo.local` hasta `trabajador05@demo.local`. Sus asignaciones son Gabriela y Yuli en cajas separadas de Oficina Garita 2, Sonia en Oficina Garita 1, Dana en Oficina Cementerio y Jesús en Oficina Kollasuyo. El sexto trabajador y las oficinas sin confirmar no se inventan. La configuración demostrativa está restringida a `local`, `testing` y `development`, conserva IDs y cuentas existentes, y no se ejecuta en producción.

## Flujo diario

- El trabajador abre la jornada y declara el saldo inicial en BOB. Una diferencia respecto al cierre anterior requiere justificación auditable.
- Registra compras con cliente, procedencia, peso, ley y precio por gramo. El subtotal completo se calcula en el servidor. Solo el efectivo realmente entregado se registra como pago y egreso de caja; el saldo restante queda como compromiso pendiente. Una compra no se bloquea por el faltante proyectado, pero los egresos efectivos siguen limitados al efectivo disponible.
- **Control de pendientes** reúne los saldos por pagar de las sucursales para gerencia. Los abonos posteriores se registran desde el recibo y descuentan caja una sola vez; el estado es **Pendiente** hasta que el saldo sea cero. El efectivo que ya llegó de otra sucursal se registra como ingreso manual en la caja que lo recibió; no crea automáticamente un movimiento en la caja de origen.
- El botón **Imprimir 2 copias · térmica 80 mm** abre el diálogo del navegador con copia cliente y copia registro del mismo recibo.
- El Reporte Diario separa el valor completo de las compras de los pagos realmente efectuados durante la jornada, y muestra el saldo pendiente actual por separado. Los pagos posteriores no cambian el reporte financiero histórico de jornadas cerradas. El cierre y conteo de billetes reflejan el efectivo físico; el saldo operativo proyectado resta los compromisos pendientes y puede ser negativo.
- **Registrar movimiento de dinero** ofrece dos tipos: Ingreso y Egreso. Sus motivos son Persona externa y Dinero recibido de otra sucursal para ingresos; Dinero enviado a otra sucursal, Persona externa y Gastos para egresos. La referencia se elige entre trabajadores activos u Otro. En movimientos entre sucursales, el menú se carga desde las sucursales activas y excluye la sucursal de la jornada; se guarda el ID junto con el nombre de sucursal como estaba al registrar. El movimiento manual afecta de inmediato solo la caja donde se registra y mantiene el control contra egresos mayores al saldo.
- La tabla **Gastos y movimientos de caja** tiene diez columnas independientes: Código, Fecha y hora, Detalle, Ingreso, Egreso, Abonos a compras pendientes, Saldo en caja, Dinero recibido de otra sucursal, Dinero enviado a otra sucursal y Observaciones. Los abonos posteriores se muestran también en la columna informativa de abonos, pero su egreso se resta del saldo una sola vez. Los pagos iniciales no aparecen como abonos posteriores.
- Gerencia ve avisos informativos de traslados manuales sin contraparte coincidente. Las declaraciones históricas y su aprobación se mantienen para no cambiar el historial; al confirmar, el sistema detecta los movimientos manuales equivalentes y evita duplicar entradas o salidas.
- Al cierre, cuenta billetes Bs 10/20/50/100/200 y monedas Bs 0,50/1/2/5. El sistema calcula el total y diferencia de arqueo y guarda nombres/CI para entrega y recepción.
- Gerencia puede configurar umbrales de efectivo en la edición de cada sucursal; Bs 100 crítico y Bs 500 bajo son valores iniciales demostrativos.

## Reportes e impresora

El PDF y XLSX se generan desde la misma representación de movimientos de `CashReportService` que usa la pantalla y reproducen sus diez columnas. El PDF usa orientación apaisada A3. El sistema opera y reporta únicamente en bolivianos (BOB); las ventas históricas en BOB se muestran separadas del total diario.

La impresión térmica usa HTML de 72 mm útiles sobre rollo de 80 mm y el controlador Windows. Configura el tamaño del papel y prueba el avance, los márgenes y la densidad con la ZKTeco ZKP8008. El cortador automático no se declara probado hasta verificarlo físicamente. Consulta [docs/RECIBOS_Y_REPORTE_AUTOMATICO.md](docs/RECIBOS_Y_REPORTE_AUTOMATICO.md).

## Pruebas

La suite PHP automatizada usa SQLite en memoria:

```powershell
php artisan test
vendor\bin\pint.bat --test
npm.cmd run build
```

Para comprobar los flujos reales en navegador y MySQL, ejecuta `npm.cmd run test:e2e`. El script crea una base temporal `sistema_oro_e2e_*`, la migra y la elimina al terminar. Requiere acceso a MySQL de pruebas mediante las credenciales de `.env`; no usa `sistema_oro_demo`. Las capturas verificadas se guardan localmente en `storage/app/testing/`.

## Datos locales y seguridad

Cada computadora conserva su propio `.env` y sus bases. No subas `.env`, capturas empresariales ni datos de caja. Las nuevas migraciones son aditivas; no uses `migrate:fresh` en un entorno con datos.
