# Respaldos y restauración

## Operación diaria

Administración abre **Más → Respaldos** para revisar la última copia verificada, la próxima ejecución y el último ensayo. **Crear ahora** ejecuta una copia manual. Para descargarla, abre el registro y confirma la contraseña de la cuenta. El ZIP se abre sin contraseña. Cualquier persona con acceso al archivo puede leer los datos. Guarda las descargas y réplicas en ubicaciones privadas. Al descargar un respaldo antiguo, el servidor genera un ZIP sin contraseña y conserva intacto el original.

El planificador genera una copia a las 03:00 de Santiago. Se conservan siete copias verificadas por omisión. Administración puede ajustar la cantidad según la cuota disponible. Las copias locales y externas más antiguas se retiran después de que una nueva copia cumple sus verificaciones. Los intentos fallidos quedan en el historial.

Los avisos de la pantalla cubren falta de configuración, pérdida de disponibilidad local, vigencia de 26 horas, fallos y falta del trabajo programado. Se concede una hora para completar la copia diaria. Si falla un intento, Administración puede crear una copia manual y contactar al responsable técnico para revisar el motivo. El responsable técnico comprueba la recuperación y el destino externo.

## Preparación técnica

1. Aplicar las migraciones nuevas con `php artisan migrate --force` dentro del procedimiento de publicación. Confirmar que PHP de consola y PHP web disponen de ZIP y del controlador PDO correspondiente.
2. Las nuevas copias se generan sin clave. Si quedan copias antiguas cifradas, conserva su clave en `RESPALDOS_CLAVE` y en una custodia separada. Para leer esas copias, PHP necesita soporte para ZIP con AES-256.
3. Habilitar acceso privado al directorio `storage/app/private/respaldos` y al espacio de trabajo. El proceso web y el planificador deben compartir el archivo de bloqueo `storage/framework/respaldos.lock`. Dimensionar el espacio para el conjunto retenido más una copia en preparación con sus datos descomprimidos. Si el proveedor informa una cuota inferior a la disponibilidad del volumen, medir esa cuota mediante el monitor del alojamiento. Opcionalmente, `RESPALDOS_ESPACIO_MINIMO` fija los bytes libres requeridos al iniciar.
4. Usar un disco privado de Laravel en un destino físicamente externo y configurar su nombre con `RESPALDOS_REPLICA_DISK`. La cuenta del destino necesita escribir, leer y retirar los objetos del prefijo exclusivo de la instalación. Un volumen externo montado en un directorio privado es compatible con el adaptador local. Para un servicio de objetos usar su adaptador compatible y probar escritura, lectura y eliminación con datos ficticios. La aplicación comprueba la huella de la réplica leyendo el objeto completo. Una copia local se identifica como tal si aún falta configurar la réplica.
5. Verificar la programación con `php artisan schedule:list`. Al publicar en el alojamiento, activar el planificador de Laravel según la guía de despliegue y comprobar que la ejecución cae a las 03:00 de Santiago. Si el proveedor carece del intervalo necesario, acordar con él una ejecución directa equivalente que llame `respaldos:crear --programado` y verificar su horario. El reporte existente mantiene su programación y se valida por separado durante la puesta en servicio del correo.
6. Configurar un monitor independiente del planificador de Laravel. Por ejemplo, un observador fuera del servidor puede invocar por SSH restringido el comando siguiente después de las 04:00 de Santiago y avisar al responsable técnico si devuelve un código distinto de cero, si expira o si falta el chequeo de ese día. `--verificar-archivos` comprueba la huella local, la lectura del inventario y la disponibilidad e integridad de la réplica. Ajustar el tiempo máximo a la velocidad del destino. Confirmar que el monitor genera un aviso simulando una ejecución omitida.

   ```sh
   php artisan respaldos:estado --verificar-archivos
   ```

La copia es una instantánea lógica de las tablas persistentes. MySQL y MariaDB usan una transacción repetible sobre InnoDB. SQLite usa una transacción de lectura consistente. El inventario incluye la versión de las migraciones, el total por tabla, las secuencias, y el tamaño y huella de cada archivo. El logo corresponde al ajuste capturado. Si cambia y su archivo se retira durante la copia, el intento falla y se conserva la copia anterior.

Guardar junto al procedimiento la versión del código, la referencia de la clave histórica si corresponde y la ubicación de la réplica. Gestionar por separado los secretos de aplicación, la configuración del servidor, conectores y credenciales. La copia excluye archivos de sesión y sesiones de base, cachés, colas, tokens de recuperación, archivos de respaldo anteriores, QR regenerables y temporales. Invalida sesiones recordadas, confirmaciones de correo pendientes y el vencimiento de las claves temporales en los datos restaurados.

Si el alojamiento carece de la extensión ZIP o del espacio de trabajo, el responsable puede usar la copia comprobable del proveedor o un servidor de respaldo con estas capacidades. Debe documentar su ubicación externa, la retención, las alertas y el ensayo de restauración antes de usarla como mecanismo operativo.

## Ensayar con una copia

1. Preparar un entorno aislado con el código de la versión respaldada. Deshabilitar el planificador y el acceso operativo y mantener `MAIL_MAILER=array`. Copiar el ZIP desde el destino externo. Solo para originales antiguos cifrados, cargar su `RESPALDOS_CLAVE` desde la custodia separada.
2. Ejecutar el ensayo con el ZIP. Por defecto crea una base SQLite temporal, comprueba el contenido, compara los recuentos de cada tabla, verifica integridad y genera el Excel de la última fecha de jornada. Después limpia los datos extraídos. Si el ensayo se ejecuta desde la instalación que generó la copia registra su fecha y duración en la pantalla. El monitor técnico también puede conservar el código de salida y la duración.

   ```sh
   php artisan respaldos:ensayar /ruta/privada/asistencia-identificador.zip
   ```

3. Para comprobar el mismo motor de producción, configurar `RESPALDOS_MYSQL_ENSAYO_URL` con el servidor MySQL o MariaDB **de ensayo**, por ejemplo `mysql://usuario:clave@servidor-aislado:3306`. La cuenta de ensayo debe poder crear, migrar y eliminar una base nueva. El comando asigna un nombre aleatorio `ensayo_…` a esa base y la elimina al terminar. Un despliegue exclusivo para ensayos puede usar SQLite en memoria como base inicial. Aplicar el esquema de la versión de la copia antes de ejecutar el ensayo para que el comando pueda registrar su resultado.

   ```sh
   php artisan respaldos:ensayar /ruta/privada/asistencia-identificador.zip --mysql
   ```

4. Para comparar las cifras y abrir la aplicación manualmente, agregar `--salida=/ruta/privada/carpeta-nueva`. El resultado conservará `ensayo.sqlite` o la nueva base indicada por consola en modo MySQL, y el logo bajo `identidad/` dentro de la carpeta elegida. Configurar otra instancia de la aplicación con esa base y copiar el logo al almacenamiento privado de esa instancia. Entrar con cuentas ficticias de ambos roles, comprobar una cuenta limitada, cotejar asistencia, jornadas nocturnas, marcas originales, correcciones, ajustes y totales de Excel con los datos declarados para esa fecha. Medir también el tiempo del ensayo manual. Retirar el destino conservado cuando termine la comprobación.
5. Ante pérdida del servidor, restaurar primero en un destino nuevo con un responsable técnico. Reconciliar las marcas posteriores a la copia, verificar usuarios activos y permisos, revisar las credenciales temporales pendientes, comprobar la configuración privada y probar el acceso antes de abrir al equipo. Usar almacenamiento de sesiones nuevo para el sitio recuperado. Conservar el entorno anterior y las copias privadas durante la reversión.

## Comprobaciones de esta entrega

- PHPUnit con SQLite en memoria y correo simulado. Cifrado y réplica, restauración sobre datos separados, conservación de jornada nocturna, marcas, corrección, contraseña y rol, logo y comparación del Excel.
- Simulación de espacio insuficiente, destino de réplica inaccesible, tarea omitida, réplica alterada y clave incorrecta. Se comprobó la conservación de la copia anterior y se rechazó la descarga de un coordinador.
- MariaDB 10.4.32 con origen y destino nuevos en un servidor temporal de loopback. Una copia de prueba se restauró a MariaDB en 2.289 s y a SQLite en 0.636 s, con cuenta, rol, identificadores, filas y cambios posteriores del origen verificados. Son tiempos de una muestra pequeña ficticia.
- Pendiente al publicar. Cuotas y cron del proveedor, tamaño de una temporada completa, destino externo real y alerta en el monitor independiente.
