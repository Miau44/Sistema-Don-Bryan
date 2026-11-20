# Sistema Don Bryan

Aplicación interna en español construida con Laravel 13, PHP 8.3+, Livewire 4, Blade, Tailwind CSS 4, Vite y MySQL 8.4/MariaDB. La zona horaria operativa es `America/La_Paz`.

El flujo actual registra compras de oro en bolivianos, caja y jornadas por trabajador, arqueo por denominación y traslados entre sucursales sujetos a conciliación de ambas puntas y aprobación administrativa. Los recibos son documentos internos, no facturas fiscales.

## Requisitos

- Windows con Laragon, PHP 8.3+, Composer 2 y MySQL 8.4/MariaDB.
- Node.js y npm.
- Extensiones PHP para Laravel/PDF/XLSX: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `ctype`, `tokenizer`, `xml`, `xmlreader`, `xmlwriter`, `dom`, `gd`, `zip`, `zlib` y `simplexml`.
- En PowerShell usa `npm.cmd` si la política local bloquea `npm.ps1`.

## Instalación

```powershell
composer install
npm.cmd ci
Copy-Item .env.example .env
```

Inicia MySQL desde Laragon y configura en `.env` una base local vacía, por ejemplo `sistema_oro_dev`. Genera la clave, migra y carga usuarios demo:

```powershell
php artisan key:generate
php artisan migrate --seed
npm.cmd run build
php artisan serve
```

Abre <http://127.0.0.1:8000/ingresar>. El seeder crea `admin@demo.local` y `trabajador01@demo.local` a `trabajador06@demo.local`, con contraseña ficticia `Demo1234!`. En un entorno compartido, reemplaza esas credenciales. El trabajador declara el efectivo en Bs al abrir jornada; no se le asigna saldo demo automáticamente.

## Flujo diario

- El trabajador abre la jornada y declara el saldo inicial en BOB. Una diferencia respecto al cierre anterior requiere justificación auditable.
- Registra compras con cliente, procedencia, peso, ley y precio por gramo. El subtotal es calculado en servidor como peso × precio y se registra como egreso de caja en BOB. Los anticipos están bloqueados hasta que exista una operación previa conciliable.
- El botón **Imprimir 2 copias · térmica 80 mm** abre el diálogo del navegador con copia cliente y copia registro del mismo recibo.
- El Reporte Diario muestra gramos y dinero pagado acumulados, gastos, saldo teórico y semáforo de caja actualizado desde el servidor.
- Para un traslado, ambos trabajadores declaran importe y referencia coincidentes. Gerencia confirma la salida y entrada juntas; las declaraciones pendientes no modifican saldos.
- Al cierre, cuenta billetes Bs 10/20/50/100/200 y monedas Bs 0,50/1/2/5. El sistema calcula el total y diferencia de arqueo y guarda nombres/CI para entrega y recepción.
- Gerencia puede configurar umbrales de efectivo en la edición de cada sucursal; Bs 100 crítico y Bs 500 bajo son valores iniciales demostrativos.

## Reportes e impresora

El PDF y XLSX se generan desde los mismos registros persistidos del Reporte Diario. Ventas y operaciones USD/PEN antiguas se conservan y se muestran aparte para auditoría; no se incluyen en los acumulados operativos nuevos.

La impresión térmica usa HTML de 72 mm útiles sobre rollo de 80 mm y el controlador Windows. Configura el tamaño del papel y prueba el avance, los márgenes y la densidad con la ZKTeco ZKP8008. El cortador automático no se declara probado hasta verificarlo físicamente. Consulta [docs/RECIBOS_Y_REPORTE_AUTOMATICO.md](docs/RECIBOS_Y_REPORTE_AUTOMATICO.md).

## Pruebas

La suite usa SQLite en memoria:

```powershell
php artisan test
vendor\bin\pint.bat --test
npm.cmd run build
```

Para comprobar el flujo contra MySQL, configura `DB_CONNECTION=mysql` y `DB_DATABASE=sistema_oro_test` en variables de entorno de esa sesión. Usa una base de pruebas aislada y vacía, nunca `sistema_oro_dev`.

## Datos locales y seguridad

Cada computadora conserva su propio `.env` y sus bases. No subas `.env`, capturas empresariales ni datos de caja. Las nuevas migraciones son aditivas; no uses `migrate:fresh` en un entorno con datos.
