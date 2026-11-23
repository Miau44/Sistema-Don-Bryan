# Verificación de la etapa 0

Auditoría técnica: 18/11/2026. Aplicación local, zona `America/La_Paz`. Datos usados: ficticios.

## Matriz por código

| Código | Estado | Implementación / evidencia | Prueba |
|---|---|---|---|
| D01 | Hecho | Sucursales con UUID/código únicos, estados, consulta y motivo de activación. `/sucursales` | Verificación de aislamiento al listar/abrir rutas |
| D02 | Hecho | Login con sesión, sin registro público, baja lógica, asignaciones con períodos; administración puede crear cargos adicionales. Solo autoridad administradora puede crear, cambiar o desactivar cuentas administradoras. | Pruebas de sesión, asignaciones y protección de administrador |
| D03 | Hecho | Permisos configurables, políticas, gates y middleware; se filtran sucursales y cajas asignadas en servidor y Livewire. Los permisos delegados no permiten elevar cuentas a administrador. | `BranchIsolationTest`, `RolePermissionsTest` |
| D04 | Hecho | Cajas por sucursal, unicamente BOB, responsable, inicio/fin de periodo. | Migraciones + seed demo; prueba de caja asignada |
| D05 | Pendiente | Saldos por sucursal/caja, etapa 1. | Fuera del alcance autorizado |
| D06 | Implementado | Consolidado de saldos por sucursal, unicamente BOB. |
| D07 | Pendiente | Gerencia avanzada, etapa 9. | Fuera del alcance autorizado |
| D08 | Pendiente | Gerencia avanzada, etapa 9. | Fuera del alcance autorizado |
| D09 | Hecho | Bitácora append-only con actor, hora, entidad, motivo y contexto; `/auditoria`. | Acciones administrativas y sesiones registradas |
| D10 | Hecho | Tipos y series internas por ámbito/año; índices únicos, transacción y bloqueo. Se añadió el ID de sucursal al componente del código para evitar colisiones entre códigos normalizados. No reserva recibos comerciales. | `InternalCodeGeneratorTest` y generación concurrente en MySQL |

| Código | Estado | Nota |
|---|---|---|
| T01 | Pendiente | Apertura diaria, etapa 1 |
| T02 | Pendiente | Ingresos, etapa 3 |
| T03 | Pendiente | Egreso por compra, etapa 2 |
| T04 | Pendiente | Libro de movimientos, etapa 1 |
| T05 | Pendiente | Traslados, etapa 5 |
| T06 | Fuera de alcance | No se habilitan monedas distintas de BOB. |
| T07 | Fuera de alcance | No se habilitan monedas distintas de BOB. |
| T08 | Pendiente | Arqueo y foto privada, etapa 1 |
| T09 | Pendiente | Cierre de jornada, etapa 1 |
| T10 | Pendiente | Cierre de sucursal, etapa 1 |
| T11 | Pendiente | Reporte web/PDF, etapa 1 |

## Criterios comprobados

- `php artisan test`: 19 pruebas aprobadas, 73 aserciones en SQLite en memoria; incluye inicio/cierre de sesión, acceso inexistente de registro público, accesos por URL y Livewire, privilegios de administrador, operaciones administrativas, auditoría y códigos internos.
- `vendor/bin/pint.bat --test`: formato aprobado.
- `composer validate --no-check-publish`: válido.
- `npm.cmd run build`: Vite produjo `public/build/manifest.json` y assets compilados.
- `npm.cmd audit`: cero vulnerabilidades detectadas.
- MySQL Laragon 8.4.3: se creó `sistema_oro_dev` tras confirmar que no existía; todas las migraciones se ejecutaron y el seeder produjo 6 sucursales, 7 cuentas, 2 cargos, 6 cajas y 6 asignaciones. Todas las tablas usan InnoDB y las relaciones tienen claves foráneas.
- Generación de códigos en MySQL: dos códigos consecutivos correctos; seis procesos simultáneos devolvieron seis folios distintos; dos sucursales con códigos que se normalizaban igual produjeron folios distintos.
- Los registros temporales de esta prueba se retiraron de la base exclusiva de auditoría; conserva solo datos demostrativos iniciales.
- El panel muestra el estado de Etapa 0; no muestra ni inventa saldos u operaciones financieras.

## Acceso local

- URL: `http://127.0.0.1:8000/ingresar` después de ejecutar `php artisan serve`.
- Administrador demo: `admin@demo.local`.
- Trabajadores demo: `trabajador01@demo.local` a `trabajador06@demo.local`.
- Contraseña ficticia de todas las cuentas: `Demo1234!`.

## Correcciones de auditoría

- La validación del cargo de usuario consultaba `roles.id` cuando el formulario envía el código del cargo; se cambió a la columna `roles.code` para habilitar la creación y edición de usuarios.
- Un usuario con permiso delegado de gestión podía elevar una cuenta existente a administrador o modificar la cuenta administradora. Se reservó esa autoridad a la cuenta administradora.
- Los códigos de sucursal `SUC-A1` y `SUCA1` producían el mismo token normalizado. El código interno ahora incorpora el ID estable de sucursal para mantener su unicidad.
- `.gitignore` ahora excluye `.env*` (excepto `.env.example`), SQLite, logs, sesiones, cachés, vistas compiladas, dependencias instaladas, build local y documentos empresariales de trabajo.
- No se implementó ninguna función de etapa 1 ni posterior. No se tocaron las referencias originales ni se desplegó el sistema.
