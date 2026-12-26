# Progreso de autogestión

Inicio local del 26 de diciembre de 2026 a las 03:10 en Chile. Rama `feature/autogestion-sistema-asistencia` desde `47a7db7`. El único documento previo sin seguimiento era el plan aprobado. Solo commits locales. La etapa 8B y toda la 9 quedan pendientes.

## 0 · Línea base

- `php vendor/bin/phpunit --do-not-cache-result` pasó 157 pruebas y 651 aserciones en 25,5 s. Se verificaron Laravel testing, SQLite en memoria y correo array. `php artisan route:list --except-vendor` dio 37 rutas y `schedule:list` dos tareas.
- Instancia MariaDB 10.4.32 aislada de XAMPP en puerto temporal, configuración de pruebas, directorio público temporal y datos ficticios con una anulación. Copia lógica restaurada en una segunda base. Ambas coinciden en 2 usuarios, 40 personas, 370 jornadas, 880 marcas, 4 correcciones, 223 horas extra y suma de IDs de jornadas 68635. Excel bruto con 370 filas contando el encabezado.
- La revisión previa generó seis vistas. La inspección visual en navegador local no fue autorizada. Verificación en dispositivos pendiente.
- Para revertir en ensayo, usar una copia de la versión anterior y restaurar el volcado en otra base. Nunca reemplazar la base del usuario.

## 1 · Bajas reversibles

Cambio local 78eabfa. Se retiran los dos borrados y el Excel rotulado como respaldo. Los períodos mantienen el mismo RUT. Las pruebas de baja, turnos y registro pasaron 63 casos con 253 aserciones. La prueba de demostración requiere vaciar primero los períodos de la base temporal y se ajustó su limpieza. Se corrigió el ingreso de la persona de prueba con jornada de noviembre.

## 2A y 2B · Roles y cuentas

Núcleo de roles en daa5354 y gestión en 32e2884. La integración incluye nuevos controles en las vistas, rutas, operaciones y consultas históricas. Primer bloque de 61 pruebas de integración superado con 475 aserciones. Los accesos sin autorización responden 403 en HTML y JSON. La relación de persona histórica se limita a nombre y RUT dentro de jornadas previamente filtradas.

## 3 a 7 · En integración

- Sesiones y recuperación simulada, claves temporales y CSRF. 13 pruebas de acceso en SQLite, 215 aserciones. En MariaDB se detectó una dependencia de autoincremento en Ajustes. Se fijó la clave única en 1.
- Ensayo de restauración de respaldo cifrado en MariaDB y SQLite. Se separó la base de pruebas de respaldo de la transacción envolvente. Ver docs/respaldos.md.
- Actualización sobre la copia de MariaDB de la etapa 0. Tras aplicar las ocho migraciones se conservaron los recuentos y la suma de horas. Excel bruto sigue en 370 filas. Solicitudes GET a trece vistas de administración devolvieron 200 con los recursos del proyecto.
- Los agentes se interrumpieron por límite de uso. El entorno programado no pudo acceder al repositorio local. El trabajo se retomó tras el mensaje del usuario del 26 de diciembre.
- Siguiente control de integración en curso con ambos motores, incluidas importación, sesiones y lotes. Revisar resultados antes de marcar las casillas. No ejecutar 8B ni 9.
