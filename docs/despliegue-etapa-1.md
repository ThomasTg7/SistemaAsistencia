# Guía de instalación y actualización

Esta guía sustituye la de la primera versión. La publicación y la conexión de servicios de cPanelHost siguen pendientes. No hay que activar envíos para probar el marcaje o generar Excel.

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

## Pendiente para la subida · 8B

Verificar en la cuenta contratada las cuotas, el almacenamiento, el cron y las versiones de PHP. La tarea antigua de las 06:00 sigue en el código y se restringió a producción. **Mantener el planificador de producción detenido hasta sustituir esa tarea y revisar sus destinatarios en 8B**. No ejecutar el comando de envío heredado con datos reales. Las copias pueden iniciarse manualmente cuando se configure su clave.

Durante 8B, probar primero SMTP con un mensaje sin datos personales y luego la recuperación de acceso y las alertas. Configurar una sola entrada de cron para el planificador de Laravel y confirmar una ejecución completa, incluidos los respaldos. Comprobar la recepción de informes ficticios y la ausencia de duplicados antes de habilitar envíos reales. Seguir el [plan de 8B](plan-autogestion.md#8b--última-entrega-al-subir-a-cpanelhost).

## Responsables y reversión

Administración gestiona cuentas, roles, bajas, correcciones y alertas de la pantalla. El responsable técnico mantiene el alojamiento, el monitor independiente, el destino de réplica, los secretos y las restauraciones. Un administrador puede generar un acceso temporal desde Usuarios. Ante la pérdida del único acceso, ver [recuperación excepcional](recuperar-acceso.md).

Si las cifras no coinciden o fallan los permisos, mantener cerrado el acceso operativo y pausar las tareas. Conservar la base actual. Recuperar la versión anterior junto con su esquema compatible en un destino separado. Si ya se registraron marcas nuevas, reconciliarlas antes de volver a abrir. Comprobar cuentas activas, accesos y horas, y documentar el resultado. Evitar una reversión automática de columnas o tablas con datos nuevos.
