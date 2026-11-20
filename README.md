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

Abre <http://127.0.0.1:8000/ingresar>. Para la demostración local, las cuentas ficticias usan `Demo1234!`: gerencia `admin@demo.local` y trabajadores `trabajador01@demo.local` hasta `trabajador06@demo.local`. El seeder de propietario abre las seis cajas, deja cinco jornadas abiertas, incluye dos compras con recibos en la sucursal 01, ingresos y gastos, un traslado conciliado y confirmado entre sucursales 01 y 02, y una jornada cerrada con arqueo en la sucursal 06. Se puede usar la sucursal 03 abierta para una demostración adicional sin movimientos previos. Estos datos son registros locales ficticios y no se ejecutan automáticamente en instalaciones productivas.

## Flujo diario

- El trabajador abre la jornada y declara el saldo inicial en BOB. Una diferencia respecto al cierre anterior requiere justificación auditable.
- Registra compras con cliente, procedencia, peso, ley y precio por gramo. El subtotal es calculado en servidor como peso × precio y se registra como egreso de caja en BOB. Los anticipos están bloqueados hasta que exista una operación previa conciliable.
- El botón **Imprimir 2 copias · térmica 80 mm** abre el diálogo del navegador con copia cliente y copia registro del mismo recibo.
- El Reporte Diario muestra gramos y dinero pagado acumulados, gastos, saldo teórico y semáforo de caja actualizado desde el servidor.
- La tabla **Gastos y movimientos de caja** mantiene en una sola vista nueve columnas: Código, Fecha y hora, Detalle, Ingreso, Egreso, Saldo en caja, Dinero recibido de otra sucursal, Dinero enviado a otra sucursal y Observaciones. El formulario único está debajo; los nombres de sucursal y las observaciones se escriben con el teclado.
- Para declarar un traslado, el trabajador escribe la sucursal de origen o destino. El nombre no autoriza el movimiento: las declaraciones pendientes quedan fuera del saldo, gerencia identifica los nombres que no coincidan con una sucursal y confirma únicamente cuando ambas partes se concilian. Una confirmación aparece una vez en cada jornada involucrada.
- Al cierre, cuenta billetes Bs 10/20/50/100/200 y monedas Bs 0,50/1/2/5. El sistema calcula el total y diferencia de arqueo y guarda nombres/CI para entrega y recepción.
- Gerencia puede configurar umbrales de efectivo en la edición de cada sucursal; Bs 100 crítico y Bs 500 bajo son valores iniciales demostrativos.

## Reportes e impresora

El PDF y XLSX se generan desde la misma representación de movimientos de `CashReportService` que usa la pantalla y reproducen sus nueve columnas. El PDF usa orientación apaisada A3 para facilitar su lectura. Ventas y operaciones USD/PEN antiguas se conservan y se muestran aparte para auditoría; no se incluyen en los acumulados operativos nuevos.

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
