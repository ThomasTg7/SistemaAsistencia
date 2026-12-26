# Progreso de autogestión

Inicio local del 26 de diciembre de 2026 a las 03:10 en Chile. Rama `feature/autogestion-sistema-asistencia` desde `47a7db7`. El único documento previo sin seguimiento era el plan aprobado. Solo commits locales. La etapa 8B y toda la 9 quedan pendientes.

## 0 · Línea base

- `php vendor/bin/phpunit --do-not-cache-result` pasó 157 pruebas y 651 aserciones en 25,5 s. Se verificaron Laravel testing, SQLite en memoria y correo array. `php artisan route:list --except-vendor` dio 37 rutas y `schedule:list` dos tareas.
- Instancia MariaDB 10.4.32 aislada de XAMPP en puerto temporal, configuración de pruebas, directorio público temporal y datos ficticios con una anulación. Copia lógica restaurada en una segunda base. Ambas coinciden en 2 usuarios, 40 personas, 370 jornadas, 880 marcas, 4 correcciones, 223 horas extra y suma de IDs de jornadas 68635. Excel bruto con 370 filas contando el encabezado.
- La revisión previa generó seis vistas. La inspección visual en navegador local no fue autorizada. Verificación en dispositivos pendiente.
- Para revertir en ensayo, usar una copia de la versión anterior y restaurar el volcado en otra base. Nunca reemplazar la base del usuario.

## En curso

Etapa 1 y preparación de los componentes independientes de permisos y respaldos. Siguiente control de integración al eliminar las operaciones destructivas.
