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

## 3 a 7 · Integración local

- Sesiones y recuperación simulada, claves temporales y CSRF. 13 pruebas de acceso en SQLite, 215 aserciones. En MariaDB se detectó una dependencia de autoincremento en Ajustes. Se fijó la clave única en 1.
- Ensayo de restauración de respaldo cifrado en MariaDB y SQLite. Se separó la base de pruebas de respaldo de la transacción envolvente. Ver docs/respaldos.md.
- Actualización sobre la copia de MariaDB de la etapa 0. Tras aplicar las ocho migraciones se conservaron los recuentos y la suma de horas. Excel bruto sigue en 370 filas. Solicitudes GET a trece vistas de administración devolvieron 200 con los recursos del proyecto.
- Los agentes se interrumpieron por límite de uso. El entorno programado no pudo acceder al repositorio local. El trabajo se retomó tras el mensaje del usuario del 26 de diciembre.
- 3 · `09c3b43`. Recuperación simulada, cierre remoto y comprobación de sesiones. Dos administradores intentando desactivarse mutuamente dejaron uno activo.
- 4 · `478dfc7`. Siete copias verificadas por defecto. Ensayos de recuperación, incidencias y alertas. Réplica real y cron pendientes de instalación.
- 5 · `f084644`. Guía, navegación, identidad, permiso de consulta de faltantes independiente, lector local y operación única por marca. Falta comprobar los equipos reales.
- 6 · `2146a76`. Excel abierto con 370 filas, incluidos los encabezados. Filtros de fecha, mes, año y temporadas.
- 7 · `40b5a85`. Lotes, traslados, impresión y carga de 80 personas con 50 bajas. Se conservaron las jornadas y coincidieron los 30 faltantes.

## 8 · Integración verificada en servidor de ensayo

- Limpieza `807ea33` y prueba de dos coordinadores `911393c`. Actividad, comprobación de marcas originales, documentación y pruebas de permisos completadas en la rama.
- `php vendor/bin/phpunit --do-not-cache-result` pasó 196 pruebas y 1.229 aserciones por motor. SQLite en memoria en 37,446 s y MariaDB 10.4.32 aislada en 77,417 s. La primera instancia temporal de MariaDB se cerró durante una repetición. La ejecución íntegra en una instancia limpia terminó bien. No se estableció la causa del cierre.
- 75 rutas, dos tareas registradas, sintaxis de 15 scripts y lectura de un PNG con jsQR comprobadas. Dos envíos simultáneos con el mismo identificador produjeron una sola marca.
- Las verificaciones de uso, aspecto visual, cámara e impresión en equipos reales siguen abiertas. Ver [informe final](informe-final-implementacion.md). No comenzar 8B ni 9.

## 8A · Revisión del 26 de diciembre

El marcaje móvil separa QR y RUT, conserva la última confirmación propia y permite consultar faltantes con el teclado abierto. Se simplificaron los filtros y la presentación de Usuarios, Roles, Ayuda y Configuración. Pasaron 201 pruebas y 1.278 aserciones por motor. Ver [evidencia y comprobaciones pendientes](revision-8a.md). La etapa 8B no se inició.

## 8B · Envío diario (29 de diciembre)

El envío diario ya no se detiene si falla la conexión SMTP: reintenta solo y Administración ve un aviso en Inicio. Se ajustó una prueba de importación que MariaDB rechazaba por usar dos empresas que solo cambiaban en una tilde. Los cinco correos comparten un diseño nuevo con el nombre AGROPLUS RM. El servidor ya funciona con HTTPS, SMTP y cron. Quedan pendientes la réplica externa de respaldos, el ensayo de restauración y las pruebas en dispositivos físicos.
