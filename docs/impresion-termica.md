# Impresión térmica directa

El botón **Imprimir 2 copias** usa QZ Tray en la computadora conectada a la impresora. Laravel entrega el recibo y firma la solicitud; QZ Tray envía ambas copias a la cola de Windows. El botón **Imprimir con navegador** conserva la alternativa manual.

## Preparación en cada computadora

1. Instalar [QZ Tray](https://qz.io/download/) y dejarlo iniciado. La impresora debe estar instalada en Windows con su controlador correcto.
2. En las preferencias del controlador, configurar el rollo de **80 mm**. Si el controlador requiere un tamaño personalizado, crearlo allí con 80 mm de ancho y un largo suficiente para el recibo. El ancho nominal del rollo no es el ancho imprimible: usar el valor admitido por el mecanismo y sus márgenes, normalmente cercano a 72 mm. No dejar A4 como papel de esa impresora.
3. Abrir un recibo, pulsar **Buscar impresoras**, elegir la impresora térmica y ajustar **Ancho imprimible**. El perfil se guarda en ese navegador y computadora. No se usa la impresora predeterminada de Windows para evitar enviar recibos a una impresora A4.
4. Activar **Corte ESC/POS** solo si el modelo y su controlador aceptan ese comando. Esta opción envía `GS V 0` después de las dos copias. Algunos modelos requieren otro comando o cortan automáticamente por configuración del controlador; en esos casos dejarla desactivada.

## Firma para impresión sin avisos de QZ Tray

QZ Tray requiere un certificado de firma confiable para imprimir sin confirmación por trabajo. Obtener el par certificado y clave privada mediante [QZ Tray: Signing](https://github.com/qzind/tray/wiki/signing). Un certificado de demostración o autofirmado puede servir en pruebas, pero no proporciona la confianza necesaria para producción en todas las computadoras.

Configurar en **Railway** y en el `.env` de **XAMPP**, por separado:

```dotenv
QZ_CERTIFICATE_BASE64=<contenido base64 de digital-certificate.txt>
QZ_PRIVATE_KEY_BASE64=<contenido base64 de private-key.pem>
```

El contenido se codifica en base64 para que los saltos de línea del PEM no rompan las variables de entorno. En PowerShell, generar cada valor con `[Convert]::ToBase64String([IO.File]::ReadAllBytes('ruta-del-archivo'))`. La clave privada debe permanecer solo en el servidor y no debe subirse al repositorio ni copiarse a la computadora de la impresora. Tras configurar variables en Laravel con caché de configuración, actualizar la caché o reiniciar el despliegue.

La primera conexión desde Chrome puede pedir permiso para acceder a la red local y QZ Tray puede pedir **Allow and Remember** para confiar en el sitio. Son permisos iniciales del navegador y QZ Tray, no diálogos de impresión por recibo. La comunicación utiliza WebSocket seguro hacia QZ Tray en `localhost`, tanto desde Railway por HTTPS como desde XAMPP. No desactivar las protecciones de Chrome ni exponer QZ Tray a la red pública.

## Uso y fallos

- Si QZ Tray no está instalado, iniciado o autorizado, la página muestra el error y permite **Imprimir con navegador**. No se registra una impresión exitosa.
- El sistema no reintenta automáticamente. Si la cola aceptó el trabajo o no se pudo confirmar el resultado, el botón directo queda bloqueado para ese recibo en la pestaña. Comprobar la salida física antes de pulsar **Autorizar reimpresión**.
- La confirmación de QZ Tray indica que el trabajo llegó a la cola, no que el papel salió correctamente. Un atasco, papel agotado o un controlador incompatible requieren revisar la impresora.
- Si el trabajo se corta, escala mal o sale en A4, corregir primero el tamaño y los márgenes en el controlador de Windows. Después ajustar el ancho imprimible en la página. La salida directa no crea un PDF A4.
