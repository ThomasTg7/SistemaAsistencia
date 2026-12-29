# Decisiones de implementación

- El esquema y las pruebas se comprueban en SQLite y en una instancia de MariaDB creada expresamente para el ensayo. Así se conserva la información local existente. No se usa el servidor del cliente.
- Los permisos operativos son delegables por rol. La gestión global y el control de cuentas quedan reservados a Administración. Cada usuario limitado tiene un alcance explícito de empresas.
- En desarrollo se usa correo simulado; el servidor usa SMTP y cron reales. El respaldo local tendrá siete copias diarias por defecto.
- El envío diario abre la conexión SMTP antes de marcarse en proceso. Un fallo al conectar no pudo entregar nada y se reintenta solo. Un corte posterior es incierto y espera la revisión de una persona para no duplicar el correo.
- Los cinco correos comparten `resources/views/emails/marco.blade.php` y llevan versión en texto. El logotipo va incrustado para que se vea sin descargar imágenes. El nombre del remitente y del diseño es siempre AGROPLUS RM; no depende de Configuración ni del `.env`.

## Decisiones aplicadas hasta la entrega 8

- Se mantiene una instalación por contratista. Una cuenta tiene un rol y alcance global o una lista de empresas. Las empresas nuevas se incluyen automáticamente solo en el alcance global. La lista vacía no concede acceso.
- El catálogo de permisos y sus dependencias están en `app/Support/CatalogoPermisos.php`. Se mantienen roles de sistema protegidos y duplicables. La columna histórica `tipo_usuario` sigue disponible durante la transición. El rol efectivo se resuelve por `rol_id`.
- Los cambios administrativos de acceso bloquean el rol de Administración y vuelven a verificar al actor dentro de la transacción. Cada sesión revalida vigencia y versión. Duración inicial de 12 horas, configurable, y clave temporal de 24 horas para un único ingreso.
- Las jornadas pertenecen a su empresa original. Tras un traslado se carga solo la identidad operativa de la persona para mostrar la jornada autorizada. Los campos privados exigen un permiso adicional. La baja cierra un período y la reactivación abre otro en la misma ficha.
- Los lotes se previsualizan y se comprueban otra vez al confirmar. La selección queda limitada a la sesión y vence a los diez minutos. Los cambios de un lote se aplican en una sola transacción. El Excel de altas permite confirmar filas válidas y reingresos por separado.
- El RUT se guarda siempre como `12.345.678-5`, venga del formulario, del Excel o del marcaje. Una migración convierte los anteriores y se detiene sin cambios si dos fichas comparten RUT. Las credenciales impresas sin puntos siguen sirviendo. Tras restaurar un respaldo anterior al cambio, ejecutar `php artisan migrate`.
- Los QR contienen solo el RUT. Se sirven bajo autorización y jsQR 1.4.0 se incluye localmente con su licencia. La confirmación de cada operación de marcaje usa un identificador único. Si no hay respuesta, se conserva el identificador en la pestaña para comprobar el resultado. No hay cola de trabajo sin conexión.
- El registro de actividad es de lectura para Administración. Los eventos se guardan en UTC y el filtro se interpreta en Santiago. Para mostrar marcas y correcciones se consulta la jornada original.
- Se conserva el módulo de postulaciones sin exponer rutas nuevas. La vista `trabaja` referencia sus scripts. También se conservan las migraciones aplicadas, las tablas históricas y los QR existentes en disco. La regla de Apache requiere verificación en el servidor.
- Los cambios se distribuyen entre commits de alcance funcional. Usar la punta integrada para desplegar, porque las rutas comunes y algunas vistas dependen de entregas posteriores. No se reescribe el historial de Git.
