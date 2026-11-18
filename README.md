# Sistema Don Bryan

Aplicación web en español construida con Laravel 13, PHP 8.3+, Livewire 4, Blade, Tailwind CSS 4, Vite y MySQL 8.4/MariaDB. La zona horaria de la aplicación es `America/La_Paz`.

El proyecto incluye administración, jornadas de caja y recibos internos de compra/venta. Al confirmar un recibo se crea en una sola transacción su movimiento financiero; el Reporte Diario, PDF y XLSX consultan los registros persistidos. Las transferencias entre sucursales y fórmulas comerciales no confirmadas siguen pendientes. Las pruebas usan SQLite en memoria de forma predeterminada y también se ejecutan contra una base MySQL de pruebas separada.

## Requisitos en Windows con Laragon

- Git para Windows con Git Credential Manager para autenticarse en GitHub.
- Laragon con PHP 8.3 o posterior y MySQL 8.4/MariaDB.
- Composer 2.
- Node.js LTS y npm.
- Extensiones PHP requeridas por Laravel y PhpSpreadsheet: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `ctype`, `tokenizer`, `xml`, `xmlreader`, `xmlwriter`, `dom`, `gd`, `zip`, `zlib` y `simplexml`.

No se requiere instalar Laravel CLI globalmente, Docker, Redis ni un proceso Node en producción. En PowerShell usa `npm.cmd` si la política local bloquea `npm.ps1`.

## Instalar en una computadora nueva

En una terminal PowerShell:

```powershell
git clone https://github.com/Miau44/Sistema-Don-Bryan.git
cd Sistema-Don-Bryan
composer install
npm.cmd ci
Copy-Item .env.example .env
```

Inicia MySQL desde Laragon y crea una base local vacía, por ejemplo `sistema_oro_dev`. En `.env`, configura `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=sistema_oro_dev`, `DB_USERNAME` y `DB_PASSWORD` según tu instalación. No copies el `.env` de otra computadora ni lo subas a Git.

Después ejecuta:

```powershell
php artisan key:generate
php artisan migrate --seed
npm.cmd run build
php artisan serve
```

Abre <http://127.0.0.1:8000/ingresar>. El seeder crea cuentas y datos demostrativos ficticios; solo se permite ejecutarlo fuera de `production`. Cambia o elimina esas cuentas antes de usar cualquier entorno compartido.

En una base local recién sembrada, la cuenta es `admin@demo.local` y la contraseña ficticia es `Demo1234!`. Las cuentas de trabajadores usan `trabajador01@demo.local` a `trabajador06@demo.local` con esa misma contraseña.

## Demostración del Reporte Diario

- Trabajador: inicia sesión con `trabajador01@demo.local` y abre <http://127.0.0.1:8000/jornadas>. La primera apertura demo muestra BOB 1.000,00, USD 0,00 y PEN 0,00.
- La jornada abierta lleva al reporte. Registra un ingreso o egreso con moneda, concepto y referencia opcional; el saldo se recalcula desde los movimientos guardados.
- Pulsa **Nuevo recibo**, elige compra o venta y completa peso, precio por gramo, cancelado efectivamente pagado/recibido, ley y moneda. El servidor asigna código, fecha, sucursal, responsable, caja y jornada; el importe cancelado crea el ingreso o egreso correspondiente.
- El código del recibo abre su detalle. Desde ahí puedes imprimir el recibo interno PDF; desde el reporte puedes descargar el Excel completo.
- En la misma pantalla, cuenta el efectivo por moneda y confirma el cierre. La diferencia queda registrada como contado menos teórico. La fotografía es opcional y se guarda en almacenamiento privado.
- Para iniciar la siguiente jornada, usa esa caja en la fecha operativa siguiente; la apertura hereda los importes contados en el cierre previo.
- Administrador: inicia sesión con `admin@demo.local` y consulta <http://127.0.0.1:8000/gerencia/saldos> para ver los seis saldos actuales y los últimos cierres separados por BOB, USD y PEN.
- En el reporte, usa **Imprimir / PDF** para descargar el documento paginado. Los pagos acumulados y cálculos comerciales que no tienen fórmula confirmada aparecen como pendientes.

URLs de recibos: formulario `/jornadas/{id}/recibos/nuevo`, detalle `/jornadas/{id}/recibos/{recibo}`, impresión `/jornadas/{id}/recibos/{recibo}/pdf` y XLSX `/jornadas/{id}/excel`.

La instalación local `sistema_oro_dev` contiene una demostración ficticia cerrada: saldo inicial BOB 10.000, venta BOB 2.000, compra BOB 3.000 y efectivo contado final BOB 9.000. En una computadora nueva el seeder conserva el valor inicial demo de BOB 1.000 por caja.

## Pruebas y verificaciones locales

```powershell
php artisan test
vendor\bin\pint.bat --test
npm.cmd run build
```

La suite automatizada usa una base SQLite temporal independiente de la base MySQL local configurada en `.env`.

Los flujos de caja y recibos, PDF y XLSX también se verifican contra `sistema_oro_test`, una base MySQL local de pruebas separada de `sistema_oro_dev`.

## Sincronizar dos computadoras

Antes de empezar a trabajar en una computadora:

```powershell
git switch main
git pull --rebase origin main
git status --short --branch
```

Al terminar un cambio:

```powershell
git status
git add ruta\de\los\archivos
git commit -m "tipo: descripción breve"
git pull --rebase origin main
git push origin main
```

Usa mensajes descriptivos, revisa `git status` antes de confirmar y sincroniza antes de empezar y antes de publicar. Si Git informa conflictos, resuélvelos archivo por archivo, ejecuta las pruebas y continúa el `rebase`; no uses `push --force`. No trabajes a la vez sobre el mismo commit desde ambas computadoras.

Para comprobar que ambas computadoras tienen el mismo commit publicado:

```powershell
git fetch origin
git rev-parse HEAD
git rev-parse origin/main
git status --short --branch
```

Los dos identificadores de `rev-parse` deben coincidir y el estado no debe mostrar cambios locales pendientes. Cada computadora conserva su propio `.env` y su propia base ficticia; las migraciones compartidas reconstruyen la estructura sin sincronizar datos locales.

## Archivos locales

No versionar `.env`, bases SQLite, logs, cachés, `vendor`, `node_modules` ni archivos temporales. `composer.lock` y `package-lock.json` sí se versionan para instalar dependencias reproducibles. Compila los assets con `npm.cmd run build` cuando prepares una instalación web.
