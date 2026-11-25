# Sistema Don Bryan

Aplicación interna en español construida con Laravel 13, PHP 8.3+, Livewire 4, Blade, Tailwind CSS 4, Vite y MySQL 8.4/MariaDB. La zona horaria operativa es `America/La_Paz`.

El flujo actual registra compras de oro en bolivianos, caja y jornadas por trabajador, arqueo por denominación y traslados entre sucursales sujetos a conciliación de ambas puntas y aprobación administrativa. Los recibos son documentos internos, no facturas fiscales.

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

Abre <http://127.0.0.1:8000/ingresar>. Para la demostración local, las cuentas ficticias usan `Demo1234!`: gerencia `admin@demo.local` y trabajadores `trabajador01@demo.local` hasta `trabajador06@demo.local`. El seeder deja preparadas las seis sucursales y crea cinco jornadas: cuatro abiertas y una cerrada con arqueo en la sucursal 06. Incluye dos compras con recibos en la sucursal 01, ingresos y gastos, y un traslado conciliado y confirmado entre sucursales 01 y 02. La sucursal 03 queda sin jornada para abrirla en vivo durante la presentación. Estos datos son registros locales ficticios y no se ejecutan automáticamente en instalaciones productivas.

## Flujo diario

- El trabajador abre la jornada y declara el saldo inicial en BOB. Una diferencia respecto al cierre anterior requiere justificación auditable.
- Registra compras con cliente, procedencia, peso, ley y precio por gramo. El subtotal completo se calcula en el servidor. Solo el efectivo realmente entregado se registra como pago y egreso de caja; el saldo restante queda como compromiso pendiente. Una compra no se bloquea por el faltante proyectado, pero los egresos efectivos siguen limitados al efectivo disponible.
- **Control de pendientes** reúne los saldos por pagar de las sucursales para gerencia. Los abonos posteriores se registran desde el recibo y descuentan caja una sola vez; el estado es **Pendiente** hasta que el saldo sea cero. El efectivo recibido de otra sucursal debe entrar mediante el traslado autorizado y aprobado antes de desembolsar un abono.
- El botón **Imprimir 2 copias · térmica 80 mm** abre el diálogo del navegador con copia cliente y copia registro del mismo recibo.
- El Reporte Diario separa el valor completo de las compras de los pagos realmente efectuados durante la jornada, y muestra el saldo pendiente actual por separado. Los pagos posteriores no cambian el reporte financiero histórico de jornadas cerradas. El cierre y conteo de billetes reflejan el efectivo físico; el saldo operativo proyectado resta los compromisos pendientes y puede ser negativo.
- La tabla **Gastos y movimientos de caja** mantiene en una sola vista nueve columnas: Código, Fecha y hora, Detalle, Ingreso, Egreso, Saldo en caja, Dinero recibido de otra sucursal, Dinero enviado a otra sucursal y Observaciones. El formulario único está debajo; los nombres de sucursal y las observaciones se escriben con el teclado.
- Para declarar un traslado, el trabajador escribe la sucursal de origen o destino. El nombre no autoriza el movimiento: las declaraciones pendientes quedan fuera del saldo, gerencia identifica los nombres que no coincidan con una sucursal y confirma únicamente cuando ambas partes se concilian. Una confirmación aparece una vez en cada jornada involucrada.
- Al cierre, cuenta billetes Bs 10/20/50/100/200 y monedas Bs 0,50/1/2/5. El sistema calcula el total y diferencia de arqueo y guarda nombres/CI para entrega y recepción.
- Gerencia puede configurar umbrales de efectivo en la edición de cada sucursal; Bs 100 crítico y Bs 500 bajo son valores iniciales demostrativos.

## Reportes e impresora

El PDF y XLSX se generan desde la misma representacion de movimientos de `CashReportService` que usa la pantalla y reproducen sus nueve columnas. El PDF usa orientacion apaisada A3. El sistema opera y reporta unicamente en bolivianos (BOB); las ventas historicas en BOB se muestran separadas del total diario.

La impresión térmica usa HTML de 72 mm útiles sobre rollo de 80 mm y el controlador Windows. Configura el tamaño del papel y prueba el avance, los márgenes y la densidad con la ZKTeco ZKP8008. El cortador automático no se declara probado hasta verificarlo físicamente. Consulta [docs/RECIBOS_Y_REPORTE_AUTOMATICO.md](docs/RECIBOS_Y_REPORTE_AUTOMATICO.md).

## Pruebas

La suite automatizada usa SQLite en memoria:

```powershell
php artisan test
vendor\bin\pint.bat --test
npm.cmd run build
```

Para comprobar el flujo contra MySQL, crea una base de pruebas vacía e independiente, por ejemplo `sistema_oro_test`, configura `DB_CONNECTION=mysql`, `DB_DATABASE=sistema_oro_test` y las credenciales de pruebas en el entorno de esa sesión y ejecuta `php artisan test`. Nunca apuntes la suite a una base de desarrollo o demostración con datos que quieras conservar.

## Datos locales y seguridad

Cada computadora conserva su propio `.env` y sus bases. No subas `.env`, capturas empresariales ni datos de caja. Las nuevas migraciones son aditivas; no uses `migrate:fresh` en un entorno con datos.
