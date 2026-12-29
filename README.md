# Sistema de asistencia

Aplicación de asistencia para un contratista con varias empresas. Usa la hora de Santiago y conserva las jornadas nocturnas según la fecha de entrada. Funciona con Laravel 12, Blade y JavaScript. El marcaje por RUT, los QR y el Excel manual funcionan sin SMTP.

## Empezar

Si ya hay datos, sigue la [guía de actualización](docs/despliegue-etapa-1.md). Los pasos siguientes corresponden a una **instalación vacía**.

1. Instala PHP compatible con `composer.lock`, Composer y las extensiones necesarias para la base, GD, XML, mbstring y ZIP. Ejecuta `composer install` y `composer check-platform-reqs`. Los scripts y estilos de asistencia se sirven desde `public`.
2. En un directorio nuevo, crea el archivo privado `.env` a partir de `.env.example`. Configura `APP_URL`, una base vacía MySQL o MariaDB, el almacenamiento, `SESSION_DRIVER=file` y `MAIL_MAILER=array`. Mantén `AUTH_RECUPERACION_CORREO=false` hasta conectar el correo con la [guía de despliegue](docs/despliegue-etapa-1.md#correo-y-tareas-programadas). En local usa `APP_ENV=local`. Revisa las variables heredadas y la caché de configuración antes de usar Artisan.
3. Genera `APP_KEY` una sola vez con `php artisan key:generate`. Confirma el destino de base y ejecuta `php artisan migrate`. Se crean los roles Administración y Coordinador. La aplicación real se instala sin datos de demostración.
4. En una terminal privada ejecuta `php artisan usuario:crear responsable "Nombre de la persona" --rol=admin`. Escribe la contraseña cuando se solicite. Cada integrante del equipo debe tener una cuenta individual.
5. Sirve solo `public/` y da acceso de escritura a `storage/` y `bootstrap/cache/`. Usa HTTPS para probar la cámara. Inicia sesión y abre **Inicio → Ver pasos**. Si ocultas la guía, puedes retomarla en **Más → Ayuda**.

Para una demostración independiente en local se puede usar `.env.local.example` como `.env.local`, una base SQLite nueva en `database/demo.sqlite` y `--env=local` en cada comando de Artisan. Genera una clave propia, migra la base y elige entre crear el primer usuario o ejecutar `php artisan db:seed --env=local` exclusivamente en esa base vacía de demostración. El [generador de ejemplo](database/seeders/DemoSeeder.php) contiene los accesos ficticios. No expongas al público esa instancia.

## Operación diaria

- **Administración** configura la identidad de la aplicación, crea empresas, revisa los turnos y agrega personas. En **Más → Usuarios y roles** crea varias cuentas de coordinación, duplica roles o define otros desde cero. Elige las empresas de cada cuenta. Las funciones globales se reservan a Administración.
- **Coordinador** abre Marcar desde Inicio y elige ingreso, salida o extra. Si la cámara falla, puede escribir el RUT. Ante **Sin confirmar**, consulta el resultado antes de repetir. No se guardan marcas sin conexión.
- **Personas** permite importar un Excel, revisar conflictos, completar reingresos por separado e imprimir credenciales. Revisa cuántas personas están seleccionadas antes de confirmar un lote. Las jornadas sin salida generan un aviso al dar de baja. Los traslados requieren cerrarlas.
- **Historial** permite filtrar por fechas, mes, año y temporada, descargar Excel y revisar correcciones según el permiso. Empezar otra temporada conserva los registros anteriores. Una empresa renombrada también se muestra con el nombre actualizado en las consultas históricas.
- **Correo de asistencia** envía cada día un ZIP con un Excel de las jornadas nuevas o corregidas. Comienza pausado. Si el servidor de correo no responde, la aplicación reintenta sola y avisa en Inicio a Administración. Si un envío queda sin confirmar, revisa la bandeja de destino e indica si llegó, para evitar duplicados.
- **Más → Actividad** permite investigar cambios. **Más → Respaldos** muestra el resultado de las copias y permite crearlas o descargarlas. Consulta la [guía de respaldos](docs/respaldos.md) para configurar una réplica y ensayar la restauración.

## Reiniciar la operación

En **Más → Configuración → Borrar datos de la operación**, Administración puede revisar el alcance y las cantidades antes de confirmar. El borrado afecta a todas las empresas y fechas. Si solo cambia la temporada, puedes conservar los registros anteriores desde Historial.

- **Solo asistencias** elimina jornadas, marcas y correcciones.
- **Asistencias y trabajadores** elimina además las fichas activas e inactivas, períodos de actividad y cambios de turno.
- **Toda la operación** elimina además temporadas, empresas, turnos y las asignaciones de cuentas a empresas. Vuelve a asignar las cuentas con acceso limitado al crear nuevas empresas.

Se conservan las cuentas, roles, configuración, registro de actividad y respaldos. No se genera una copia automática. Antes de borrar datos que quieras conservar, guarda y verifica un respaldo. Detén el marcaje y las cargas durante el reinicio. La confirmación requiere la contraseña actual y escribir **BORRAR**. Si pasan diez minutos o cambian las cantidades, vuelve a revisar la selección.

## Pruebas aisladas

En una copia de desarrollo con dependencias de prueba, clave propia y sin configuración cacheada, verifica que no haya variables de producción. Ejemplo en una sesión nueva de PowerShell para SQLite en memoria.

```powershell
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:DB_URL = ''
$env:MAIL_MAILER = 'array'
$env:SESSION_DRIVER = 'array'
$env:CACHE_STORE = 'array'
$env:QUEUE_CONNECTION = 'sync'
php vendor/bin/phpunit --do-not-cache-result
php artisan route:list --except-vendor
php artisan schedule:list
```

La suite vuelve a crear tablas de prueba. Para repetirla en MariaDB, utiliza un servidor de ensayo con base desechable, credenciales exclusivas y permiso para crear bases temporales de restauración. No apuntes las pruebas a la base de uso diario.

## Diagnóstico

| Síntoma | Primera comprobación |
|---|---|
| Falta una opción o aparece 403 | Revisar rol, empresas asignadas, estado de la cuenta y si debe cambiar su contraseña. |
| Se perdió la contraseña | Usar otra cuenta de Administración y [recuperar el acceso](docs/recuperar-acceso.md). |
| No se puede marcar | Comprobar conexión, sesión, persona activa, período vigente, empresa y turno. |
| Respaldo vencido | Ver el último intento y revisar con soporte el planificador, la clave, el destino y el espacio disponible. |
| No llega el correo diario | Leer el aviso de Inicio y abrir **Más → Correo de asistencia**. Si no hay aviso, comprobar que el cron ejecute `php artisan schedule:run` cada minuto. Mientras tanto, usar Historial → Exportar Excel. |

Consulta el [plan](docs/plan-autogestion.md), el [registro de progreso](docs/progreso-implementacion.md) y el [informe de implementación](docs/informe-final-implementacion.md).
