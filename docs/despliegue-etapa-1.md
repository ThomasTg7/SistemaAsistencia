# Guía de instalación y actualización

Esta guía sustituye la de la primera versión. La aplicación está publicada en cPanelHost con HTTPS, correo y cron configurados. En ese servidor, las actualizaciones se publican desde `main` con el script `~/publicar-asistencia`. En una instalación nueva, el envío diario de asistencia comienza pausado.

## Instalación vacía

Seguir el [README](../README.md). Usar una base nueva, un usuario de base propio, una clave de aplicación única y una cuenta real de Administración. No importar usuarios de ejemplo. Antes de abrir el servicio, configurar HTTPS, el directorio web `public/`, `APP_DEBUG=false` y las cookies seguras. Confirmar que PHP web y consola son compatibles con `composer.lock`.

## Actualización de una instalación existente

1. Registrar la versión de código y la lista de migraciones. Confirmar que la instalación usa el esquema de jornadas. Si las tablas difieren, comparar el esquema en una copia antes de intentar una actualización. Revisar que los valores históricos de `usuarios.tipo_usuario` sean `admin` o `coordinador`. La migración se detiene ante un valor desconocido.
2. Inventariar trabajadores, empresas, turnos, usuarios, jornadas, marcas y correcciones. Guardar sumas de horas, identificadores, totales del Excel, configuración y archivos privados. Hacer una copia completa y probar su restauración en otro entorno. Custodiar por separado `APP_KEY`, la clave de los respaldos y el entorno privado. Conservar las claves existentes.
3. Ensayar con una copia separada y correo simulado. Reservar una ventana sin marcajes, detener las tareas programadas y generar la copia definitiva antes de publicar. Instalar las dependencias de la versión con `composer install --no-dev --optimize-autoloader` y comprobar las extensiones. Revisar el destino de la conexión y la configuración efectiva.
4. Aplicar solo migraciones pendientes con `php artisan migrate --force`. No reiniciar el esquema ni ejecutar generadores de datos de prueba. Revisar `php artisan migrate:status`. Cada cuenta anterior mantiene su identificador y recibe el rol inicial equivalente y acceso a todas las empresas. Cada trabajador recibe su primer período desde la fecha de ingreso.
5. Verificar los totales y las preferencias. Probar ambos roles, una empresa restringida, un turno nocturno, una baja y el reingreso con el mismo RUT. Revisar entrada, salida, exportación y actividad antes de abrir al equipo. No usar el código antiguo con roles personalizados.
6. Comprobar credenciales impresas anteriores y nuevas. El PNG se genera en la ruta autenticada. No copiar `public/qrcodes` al despliegue. El archivo `public/.htaccess` deniega ese directorio con Apache y mod_rewrite si se autorizan las reglas locales. En otros servidores aplicar la protección equivalente. Comprobar que la URL directa devuelve 403 o 404. Retirar las copias públicas del despliegue tras hacer inventario y comprobar compatibilidad. El historial Git anterior puede contener imágenes.
7. Acordar una primera restauración con la [guía de respaldos](respaldos.md). Configurar una réplica externa privada y comprobar desde un monitor independiente `php artisan respaldos:estado --verificar-archivos`. Un resultado distinto de cero exige revisar el aviso. La pantalla de respaldos ayuda a diagnosticar fallos aunque no haya correo.

## Correo y tareas programadas

La tarea antigua de las 06:00 ya no existe. El planificador ejecuta dos tareas: el respaldo diario a las 03:00 de Santiago y, solo con `APP_ENV=production`, la revisión del correo de asistencia cada minuto. Ese correo se envía a la hora elegida y comienza pausado.

1. Verificar en la cuenta contratada las cuotas, el almacenamiento, el intervalo de cron y la versión de PHP de consola.
2. Crear la casilla emisora y completar en el `.env` del servidor `MAIL_MAILER=smtp`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` y `MAIL_FROM_ADDRESS`. Para el puerto 465 usar `MAIL_SCHEME=smtps`; para el 587, `MAIL_SCHEME=smtp`. La aplicación no lee `MAIL_ENCRYPTION`. Confirmar `APP_ENV=production` y `APP_DEBUG=false`. Después ejecutar `php artisan config:cache`.
3. En Historial, elegir filtros sin jornadas y usar **Enviar prueba**: manda un mensaje sin datos personales. Confirmar la recepción y revisar la carpeta de spam.
4. Con el correo comprobado, usar `AUTH_RECUPERACION_CORREO=true`, repetir `php artisan config:cache` y probar la recuperación de acceso.
5. Crear una sola entrada de cron, cada minuto, con las rutas absolutas del servidor:

   ```sh
   * * * * * /ruta/a/php /ruta/a/la/aplicacion/artisan schedule:run >> /dev/null 2>&1
   ```

   Comprobar las tareas con `php artisan schedule:list` y al día siguiente la copia programada en **Más → Respaldos**.
6. En **Más → Correo de asistencia**, elegir destino y hora, y activar el envío. El primer correo incluye todo lo pendiente hasta el día anterior. Revisar el resultado del primer día completo.

Si no se puede conectar con el servidor de correo o este rechaza el mensaje de forma temporal, la aplicación hace tres intentos separados por 15 minutos y luego uno por hora. Un rechazo definitivo exige revisar la dirección y guardar la configuración. Si la conexión se corta durante la entrega, el envío queda sin confirmar y se detiene para no duplicarlo. En todos los casos Administración ve un aviso en Inicio.

## Responsables y reversión

Administración gestiona cuentas, roles, bajas, correcciones y alertas de la pantalla. El responsable técnico mantiene el alojamiento, el monitor independiente, el destino de réplica, los secretos y las restauraciones. Un administrador puede generar un acceso temporal desde Usuarios. Ante la pérdida del único acceso, ver [recuperación excepcional](recuperar-acceso.md).

Si las cifras no coinciden o fallan los permisos, mantener cerrado el acceso operativo y pausar las tareas. Conservar la base actual. Recuperar la versión anterior junto con su esquema compatible en un destino separado. Si ya se registraron marcas nuevas, reconciliarlas antes de volver a abrir. Comprobar cuentas activas, accesos y horas, y documentar el resultado. Evitar una reversión automática de columnas o tablas con datos nuevos.
