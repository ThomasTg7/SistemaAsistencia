# Informe de autogestión · 26 de diciembre de 2026

> Refleja el estado de ese día. Después se integró la rama en `main` y se publicó en cPanelHost y se implementó el envío diario de asistencia. Para actualizar, seguir la [guía de despliegue](despliegue-etapa-1.md).

## Alcance

Rama local `feature/autogestion-sistema-asistencia`, base `47a7db7`. Se integró el código de las entregas 0 a 8 con tres agentes de apoyo para accesos, respaldos y personas. La versión queda para revisión local. Faltan las pruebas físicas y de experiencia de uso de las entregas 5 y 8. Las entregas 8B y 9 siguen sin iniciar. No se han publicado cambios, conectado el hosting, cambiado el entorno del cliente ni enviado correos reales.

## Qué puede hacer el equipo

1. Administración puede usar la guía inicial, revisar su empresa y turnos, agregar personas e imprimir credenciales. Puede ocultar la guía y volver a abrirla desde Ayuda.
2. En **Más → Usuarios y roles** puede crear varias cuentas por rol, asignar empresas, emitir claves temporales, cerrar sesiones y desactivar cuentas. Solo existen dos roles iniciales protegidos. Los roles personalizados se pueden crear desde cero o duplicando acciones delegables.
3. Un coordinador puede marcar con RUT o QR y consultar faltantes. Los campos privados, las correcciones, las anulaciones y el Excel se controlan por permisos. Una marca incierta se puede consultar sin duplicarla.
4. Desde Personas se pueden revisar altas y reingresos por separado, cambiar turnos, trasladar, imprimir y dar de baja por lotes. Se conservan los identificadores, los períodos y las jornadas anteriores.
5. Historial permite guardar temporadas y filtrar por fecha, mes, año, empresa, turno, estado o búsqueda. Actividad permite revisar la autoría y consultar las marcas originales y las correcciones de cada jornada afectada.
6. Administración puede revisar y descargar respaldos cifrados. La programación diaria de las 03:00 de Santiago requiere un planificador activo. La retención inicial es de siete copias verificadas y se puede ajustar.

## Cambios por entrega

Cada referencia identifica el cambio principal. El código común de rutas, autorización y vistas se integró en varias entregas. Para consultar la lista exacta de archivos de un cambio usar `git show --stat <referencia>`. Para revisar el conjunto usar `git diff --stat 47a7db7 HEAD`. La versión comprobada es la punta integrada de la rama.

| Entrega | Referencia | Archivos y datos principales | Evidencia |
|---|---|---|---|
| 0 | `13e51dc` | Plan, decisiones y progreso. Sin cambio de esquema. | 157 pruebas iniciales y restauración de la muestra. |
| 1 | `78eabfa` | `BajaOperativa`, períodos, actividad y jornadas. | Bajas reversibles, conservación de marcas y rechazo de borrados. |
| 2A | `daa5354` | `CatalogoPermisos`, `Rol`, `Usuario`, proveedor de alcance y migración de cuentas. | Permisos por acción, empresa y jornada de origen. |
| 2B | `32e2884` | Controladores y vistas de Accesos, Usuarios y Roles. | Dos coordinadores, Recepción, Informes, reasignación y último administrador. |
| 3 | `09c3b43` | Middleware, autenticación, correo simulado, recuperación y versión de sesión. | Caducidad, revocación, archivos, base de datos y CSRF. |
| 4 | `478dfc7` | `app/Respaldos`, comandos, configuración, rutas, modelos y vista de copias. | Ensayos en bases separadas, fallos y alertas. |
| 5 | `f084644` | Configuración, Inicio, Ayuda, Más, navegación, confirmaciones, jsQR y controles comunes. | Vistas HTTP, ajustes, guía y reintentos. Revisión visual pendiente. |
| 6 | `2146a76` | Historial, filtros, temporadas y registro de exportación. | Cotejo con el Excel generado y reabierto. |
| 7 | `40b5a85` | Personas, importación, lotes, traslados, credenciales y turnos. | Recorrido con 80 personas y 50 bajas, validación al confirmar y permisos. |
| 8 | `807ea33` y `911393c` | Limpieza, prueba de delegación, documentación y verificaciones de integración. El panel de actividad se integró junto con Más. | Pruebas automáticas y concurrencia. Dispositivos físicos pendientes. |

Ocho migraciones nuevas en `database/migrations/2026_12_26_*` agregan actividad, períodos, roles y alcance, estado de cuentas, recuperación y sesiones, respaldos, ajustes con temporadas e identificadores de marca. Se mantiene la columna histórica de rol. El nombre de empresa corregido se refleja en las consultas anteriores. Las jornadas conservan su empresa, turno y horario de origen.

## Pruebas y resultados

- **Línea base y actualización.** MariaDB 10.4.32 temporal en loopback con datos ficticios y una anulación. Se restauró un volcado previo en otra base y se aplicaron las ocho migraciones. Se mantuvieron los 2 usuarios, 40 trabajadores, 370 jornadas, 880 marcas, 4 correcciones y 223 horas extra. La suma de identificadores de jornadas siguió siendo 68.635. Una segunda ejecución conservó una cuenta desactivada y las preferencias de prueba.
- **Excel manual.** El Registro Bruto tenía 370 filas, incluido el encabezado, antes y después. PhpSpreadsheet reabrió el XLSX de 37.438 bytes en el ensayo. Su generación tardó 0,769 s con pico de memoria del proceso de 72 MiB, 24 MiB adicionales sobre la base del proceso. Las cifras corresponden solo a la muestra local.
- **Permisos y concurrencia.** En MariaDB se sincronizaron dos procesos con administradores intentando desactivarse entre sí. Se registró una desactivación, con respuestas 302 y 403 y un administrador activo. Dos solicitudes simultáneas con el mismo identificador de operación devolvieron 201 y 200 y produjeron una sola marca. Es un ensayo de servidor con dos procesos.
- **Temporada.** La prueba detectó una fila duplicada, importó 80 personas, reconoció a las 80 en una segunda revisión y asignó otro turno. La hoja de impresión contenía 80 credenciales. Tras marcar ingreso y salida y dar de baja a 50 personas, el Registro Bruto fue idéntico y las 30 restantes coincidieron con los faltantes.
- **Respaldos.** Se ensayaron la restauración de una copia cifrada, réplica de prueba, espacio insuficiente, destino no disponible, alteración, ausencia de ejecución y rechazo a un coordinador. En la prueba específica, la restauración a MariaDB tomó 2,289 s y a SQLite 0,636 s. Consultar [procedimiento y límites](respaldos.md).
- **Interfaz.** Trece vistas autenticadas respondieron 200 desde Laravel. `php artisan route:list --except-vendor` enumeró 75 rutas y `php artisan schedule:list` mostró dos tareas. Se comprobó la sintaxis de 15 scripts con `node --check` y la compatibilidad de declaraciones en los grupos de scripts compartidos. El lector jsQR local decodificó el RUT esperado en un PNG de 320 × 320 generado por PHP.
- **Suite completa.** `php vendor/bin/phpunit --do-not-cache-result` pasó 196 pruebas con 1.229 aserciones tanto en SQLite en memoria (37,446 s) como en MariaDB 10.4.32 (77,417 s). PHP 8.2.12, PHPUnit 11.5.33, 136 MiB de pico de la suite en cada motor y correo simulado. Se usó MariaDB como motor compatible con MySQL. No se probó la versión de MySQL del alojamiento.

## Incidencias y limpieza

- La ejecución nocturna se interrumpió por el límite de uso y se reanudó al recibir la indicación del usuario. La programación horaria terminaba a las 09:00 de Santiago. Al consultar sus registros aparecían cinco de las seis ejecuciones esperadas. La de las 08:00 informó que no podía acceder al repositorio local. No consta la comprobación de las 09:00. No se extendió la programación.
- En MariaDB se corrigió una diferencia de autoincremento en los ajustes y una actualización automática de la fecha de comienzo de los respaldos. Una ejecución integrada de 195 pruebas pasó. En la primera repetición con 196 pruebas se cerró el proceso temporal de MariaDB durante la sección de respaldos, sin diagnóstico suficiente. Se creó una segunda instancia y pasó la suite completa. Antes de publicar conviene repetir el ensayo en el motor y versión del alojamiento.
- Se retiraron los archivos vacíos `php` y `prepareBindings($bindings)`, la vista de bienvenida, `styles6.css`, la tarea de ejemplo y una comprobación trivial. Se conservan el módulo de postulaciones y sus scripts, sin activarlos. Las pruebas de acceso inicial y de bootstrap se conservaron con un nombre descriptivo.
- Nueve imágenes históricas de QR salieron del índice de Git y siguen en el disco local. Se detuvo la generación pública y se agregó una regla para Apache. El servidor integrado de PHP ignora `.htaccess`. Evitar exponer ese directorio a terceros. La regla debe verificarse en el servidor y los archivos históricos deben revisarse antes de una publicación.
- Los servidores de ensayo quedaron detenidos. La política del entorno rechazó la eliminación recursiva de las dos carpetas temporales con datos ficticios. Quedaron unos 556 MiB fuera del repositorio en `%TEMP%\asist_g2hhejxsqzo` y `%TEMP%\asistencia-backup-mariadb-3975c80250074fa6bdc35231313ce6e5`.

## Comprobaciones pendientes antes de publicar

| Responsable | Prueba y resultado esperado |
|---|---|
| Administración y un usuario nuevo | Recorrer la guía sin ayuda, crear empresa, revisar turnos, crear una persona, imprimir y marcar. Comprobar la claridad de los textos y mensajes. |
| Equipo de pruebas | Revisar escritorio, Android e iPhone por HTTPS desde 360 px. Comprobar navegación, foco, teclado, etiquetas, contraste, mensajes sin sonido y nombres largos. La revisión en navegador local no quedó autorizada. |
| Coordinación | Probar cámara física, permiso denegado, RUT manual, credenciales anteriores y nuevas, impresión en papel, dos teléfonos, cambio de turno a medianoche, sesión vencida, red lenta y pérdida de conexión durante la confirmación. |
| Responsable técnico | Ensayar actualización con el motor objetivo, comprobar accesos directos a archivos antiguos, revisar capacidad y repetir la restauración en un destino aislado. Verificar alertas y vigilancia independiente de la tarea diaria. |
| Responsable técnico y Administración, solo en 8B | Verificar cPanelHost, cuotas, HTTPS, réplica externa, SMTP y cron. Sustituir la tarea de envío heredada antes de activar el planificador en producción. Validar casillas, recuperación y entrega de reportes con datos ficticios. |

La etapa 9 queda aplazada. No se agregaron licencias y ausencias, QR revocables ni marcaje sin conexión.

## Publicación y vuelta atrás

Seguir la [guía de actualización](despliegue-etapa-1.md), la [restauración](respaldos.md) y la [recuperación de acceso](recuperar-acceso.md). El respaldo verificado y el esquema compatible son la referencia de reversión de todas las entregas. Si se recibieron marcas después de la copia, conservarlas y conciliarlas antes de restaurar. No desplegar commits intermedios de la rama por separado.
