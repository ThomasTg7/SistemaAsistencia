# Despliegue de la etapa 1

Esta versión usa una base de datos nueva y vacía. No lee ni modifica la base anterior.

## Probar en un computador

No requiere XAMPP ni MySQL. Desde la carpeta del proyecto, en PowerShell:

```powershell
Copy-Item .env.local.example .env.local
New-Item -ItemType File database/demo.sqlite
php artisan key:generate --env=local
php artisan migrate:fresh --seed --env=local
php artisan serve --env=local --port=8010
```

Abre `http://localhost:8010`. Los usuarios y la clave de ejemplo están en `database/seeders/DemoSeeder.php`.

`migrate:fresh` borra la base que indique el entorno. Usa siempre `--env=local` y nunca lo ejecutes en el servidor.

## Antes de publicar

1. Exporta la base actual desde phpMyAdmin y guarda el archivo fuera del servidor.
2. Copia la carpeta `public/qrcodes`.
3. Anota la versión publicada: `git rev-parse HEAD`.
4. Crea en cPanel una base MySQL nueva y vacía, y asígnale el usuario de la aplicación.

Los trabajadores de la base anterior no se traspasan. Una credencial impresa sigue sirviendo si la persona se crea con el mismo RUT.

## Publicar

1. `php artisan down`
2. Sube el código y ejecuta `composer install --no-dev --optimize-autoloader`.
3. En `.env`, cambia `DB_DATABASE` a la base nueva y agrega `REPORTE_DESTINO` con el correo que recibe el Excel diario. Mantén `APP_ENV=production` y `APP_DEBUG=false`.
4. `php artisan optimize:clear`. Es obligatorio: las rutas guardadas de la versión anterior ocultan las nuevas.
5. `php artisan migrate --force`
6. `php artisan usuario:crear admin "Nombre Apellido"`. Pide la contraseña sin mostrarla. Para un coordinador, agrega `--rol=coordinador`.
7. `php artisan up`

El sitio debe usar HTTPS: sin él, los teléfonos no permiten abrir la cámara.

## Comprobar

1. Entra con el usuario nuevo y crea una empresa. Debe aparecer con turnos Día y Noche.
2. Crea una persona y marca su ingreso con el QR desde un teléfono.
3. Revisa la marca en Historial y descarga el Excel.
4. Ejecuta `php artisan app:send-scheduled-report` y confirma que llega el correo.
5. Confirma en cPanel que la tarea programada `php artisan schedule:run` sigue activa.

## Volver atrás

1. `php artisan down`
2. Vuelve a la versión anotada y ejecuta `composer install --no-dev --optimize-autoloader`.
3. En `.env`, devuelve `DB_DATABASE` a la base anterior.
4. `php artisan optimize:clear` y `php artisan up`.

La base anterior queda como estaba. Las marcas hechas con la versión nueva quedan solo en la base nueva.
