# Rediseño visual de Sistema Don Bryan

## Identidad y navegación

La interfaz usa variables CSS para la paleta de marca: azul marino `#1E293B`, azul oscuro `#243447`, naranja `#FF5A1F`, fondo `#F1F5F9` y bordes `#DCE3EB`. La tipografía es sans serif local con una pila compatible con Inter y Segoe UI; no requiere fuentes remotas.

El menú lateral muestra rutas existentes de acuerdo con los permisos. En pantallas pequeñas se abre como panel móvil. El enlace de perfil es de consulta y muestra usuario, cargo y sucursales disponibles. “Compras y recibos” permanece junto a Reporte Diario porque sus rutas operativas parten de una jornada.

Los indicadores del panel leen los servicios actuales de reporte y consolidación. No duplican fórmulas de caja o compras.

## Reporte Diario PDF

Se conserva el tamaño A3 horizontal y las diez columnas de movimientos. El PDF no presenta la sección de histórico y auditoría; los datos históricos y la auditoría permanecen en sus tablas y vistas correspondientes. Resumen y conteo aprovechan el ancho en dos columnas.

Los PNG fuente se conservan en `public/images/pdf-watermarks/`. Las imágenes `*_marca_de_agua.png` son derivados con alfa incorporada para Dompdf: símbolo al 18 % y olla al 13 %. Se regeneran con `php scripts/generate-cash-report-watermarks.php`; el script conserva las proporciones, colores y transparencia de los originales. No se aplican al recibo térmico y las imágenes fuente no se alteran.

El fondo del PDF coloca las imágenes en una capa fija con el contenido por delante y usa paneles semitransparentes para que las marcas sigan visibles debajo de tablas sin perder contraste. Dompdf declara soporte para `position`, `z-index`, `opacity` y fondos transparentes; se valida además el archivo renderizado, porque el orden real de capas depende de la composición HTML.

## Verificación visual

Las pruebas de Chromium guardan capturas y un PDF de demostración en `storage/app/testing/visual/`. El PDF puede renderizarse para inspección página por página; en el entorno de desarrollo se usó PyMuPDF. La base MySQL utilizada por `npm run test:e2e` es temporal y se elimina al terminar.

Comandos de verificación:

```powershell
npm run build
npm run test:e2e
```
