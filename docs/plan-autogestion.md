# Plan de implementación de la autogestión de SistemaAsistencia

**Estado** · Código integrado en `main` hasta la entrega 8A, más el envío diario de asistencia de 8B. Publicado en cPanelHost con HTTPS, correo y cron configurados. Falta comprobar la réplica externa y la restauración de respaldos, y probar en dispositivos físicos. Para actualizar, seguir la [guía de despliegue](despliegue-etapa-1.md). Ver también el [informe del 26 de diciembre](informe-final-implementacion.md) y las [pruebas móviles de 8A](revision-8a.md). No iniciar 9.

## Resultado esperado

Después de la instalación, una persona de Administración puede preparar una temporada, delegar tareas, recuperar accesos, corregir errores, controlar reportes y comprobar respaldos desde la aplicación. El coordinador puede entrar y marcar con un toque desde Inicio. Una instalación pertenece a un contratista con varias empresas. Conservar Laravel, Blade, JavaScript, MySQL en producción, SQLite en pruebas y la hora de Chile.

La instalación incluye configurar HTTPS, correo, almacenamiento privado externo, planificador, monitoreo y primera cuenta. El proveedor o responsable técnico conserva las tareas de infraestructura, actualizaciones y recuperación ante pérdida total del servidor. Documentar quién recibe cada alerta y qué puede resolver desde la aplicación.

**Correo y reportes al final.** Hasta completar la entrega 8, trabajar sin cuenta de hosting, credenciales SMTP ni envíos externos. Usar correo simulado en pruebas y datos ficticios. Reservar el módulo de reportes automáticos, la casilla real, la verificación de correo y el cron de cPanelHost para la entrega 8B, al subir el sitio. La descarga manual de Excel, el marcaje y la gestión de cuentas siguen disponibles sin correo.

## Cómo ejecutar este plan con GPT Sol

1. Trabajar **una entrega por vez**, en orden. Cada fila debe poder revisarse por separado. Las entregas 0 a 8B forman la versión de autogestión. Las ampliaciones 9A a 9C se evalúan después, sin complicar la primera versión.
2. Al empezar, consultar las instrucciones vigentes del repositorio, el estado de Git, los cambios desde la base y las pruebas relacionadas. Si algo ya funciona, conservarlo y cubrirlo con pruebas. No sobrescribir trabajo ajeno.
3. Antes de cambiar un comportamiento, escribir el caso de aceptación que lo demuestra. Implementar servidor, interfaz, mensajes y pruebas juntos. Reutilizar servicios y componentes existentes. Actualizar solo las pruebas cuyo requisito cambió y explicar el cambio.
4. Cerrar cada entrega con la lista de archivos, migraciones y datos afectados, comandos ejecutados, resultados, comprobaciones pendientes, pasos de publicación y vuelta atrás. Marcar la casilla solo con evidencia. No publicar en producción como parte de una tarea de desarrollo.

| Entrega | Objetivo comprobable | Depende de |
|---|---|---|
| [x] 0 | Reproducir el sistema y ensayar una actualización sin pérdida | Base actual |
| [x] 1 | Retirar borrados destructivos y preservar el historial | 0 |
| [x] 2A | Autorizar cada operación por permiso y empresa | 1 |
| [x] 2B | Crear roles y asignarlos a cuentas individuales | 2A |
| [x] 3 | Recuperar accesos y cerrar sesiones | 2B |
| [x] 4 | Automatizar y comprobar respaldos recuperables en ensayo. Infraestructura real en 8B | 3 |
| [ ] 5 | Guiar el primer ingreso y simplificar la navegación. Revisado en navegador, pendiente uso en dispositivos físicos | 4 |
| [x] 6 | Verificar el Excel manual sin depender de correo | 5 |
| [x] 7 | Preparar temporadas y operar en terreno. Credenciales y lotes probados por software, cámara e impresión física en 8 | 6 |
| [ ] 8 | Revisar actividad, limpiar y probar antes de subir. Implementado, pendientes las pruebas en equipos reales | 7 |
| [x] 8A | Corregir el marcaje móvil, filtros y presentación de accesos. Verificación local en navegador | 8 |
| [ ] 8B | Al subir a cPanelHost, conectar correo y verificar la entrega. Publicado con correo y cron configurados, pendientes la réplica externa y el ensayo de restauración | 8A |

## 0 · Línea base y protección de datos

- Ejecutar `php vendor/bin/phpunit --do-not-cache-result` con el entorno de prueba y SQLite en memoria verificados. La revisión anterior obtuvo 157 pruebas y 651 aserciones. Registrar el resultado actual, sin fijar ese número como requisito.
- Inventariar las rutas con `php artisan route:list`, las vistas, los scripts y las tareas programadas. Capturar Inicio, Marcar, Personas, Historial, Turnos y Mi cuenta en escritorio y móvil con datos ficticios. Probar también una instalación vacía.
- Preparar una base MySQL de ensayo con cuentas de ambos tipos, dos empresas, turnos coincidentes y nocturnos, cambios puntuales, asistencias, correcciones y anulaciones. Guardar una copia recuperable antes de migrar. Comparar identificadores, recuentos, horas y totales de Excel antes y después.
- Usar migraciones nuevas y aditivas. Separar la eliminación de columnas antiguas de la publicación que deja de usarlas. Ensayar la recuperación en una base distinta. Nunca aplicar `migrate:fresh` ni datos de demostración sobre una instalación con registros reales.

**Aceptación.** Pasan las pruebas de referencia o se documentan fallos previos reproducibles. La copia de ensayo se restaura, permite iniciar sesión y reproduce los totales. Se conoce el procedimiento para revertir cada cambio.

## 1 · Historial protegido y bajas reversibles

**Puntos de partida.** [Rutas](../routes/web.php), [TrabajadorController](../app/Http/Controllers/TrabajadorController.php), [HistorialController](../app/Http/Controllers/HistorialController.php), [TurnoVigente](../app/Asistencia/TurnoVigente.php), [RegistrarMarca](../app/Asistencia/RegistrarMarca.php) y [ReporteAsistencia](../app/Asistencia/ReporteAsistencia.php).

- Retirar «Eliminar todo» y el borrado físico de trabajadores de botones, diálogos, scripts y rutas. Retirar o reconducir la descarga llamada «respaldo completo» a «Exportar historial». Mantener la anulación con motivo y la conservación de marcas originales.
- Añadir estado de trabajador y períodos de actividad con fechas de ingreso y retiro. Inicializar los existentes como activos desde su ingreso. Conservar el mismo ID y RUT al reactivar. No sobrescribir períodos anteriores. En Personas abrir en Activos y ofrecer Inactivos y Todos.
- En bajas individuales y por lote, avisar si hay jornadas sin salida y permitir la baja conservando las marcas originales. Mantener la confirmación de cambios de turno futuros. Los traslados y la desactivación de empresas sí requieren cerrar las jornadas abiertas y volver a validarlas dentro de la transacción.
- Excluir inactivos de marcaje ordinario, faltantes, selección operativa y tablero. Agrupar las condiciones de turno habitual y excepcional para que ambas respeten el estado. Conservar fichas históricas, Excel y correcciones autorizadas para fechas válidas. Respetar la fecha de jornada al cruzar medianoche.
- Crear desde aquí el registro básico de actividad administrativa, con actor estable, fecha, acción, recurso, empresa cuando corresponda y cambios relevantes. Registrar la operación exitosa en la misma transacción. Excluir claves, enlaces de recuperación y datos personales innecesarios. Ampliarlo en cada entrega.

**Aceptación.** Dar de baja, filtrar, reactivar y volver a marcar con el mismo RUT sin perder jornadas ni duplicar personas. Una baja durante un turno nocturno se bloquea. Las rutas antiguas de borrado dejan de funcionar incluso para Administración. Actualizar el caso anterior de borrado en `HistorialTest` y probar que las filas siguen intactas.

## 2A · Dos roles iniciales y permisos por acción

**Decisión de producto.** Crear exactamente **Administración** y **Coordinador**. Se permiten varias cuentas de cada uno. Un usuario tiene un rol y un alcance de empresas. Los roles iniciales quedan protegidos y se pueden duplicar. Para variar sus permisos, crear un rol personalizado. No habrá permisos sueltos por usuario ni combinaciones de varios roles.

### Matriz inicial

Cada clave de una fila es una casilla independiente, excepto las funciones comunes y las reservadas. Administración tiene todas las funciones disponibles. El editor muestra etiquetas en español y una frase de ayuda.

| Función | Claves propuestas | Coordinador | Personalizable |
|---|---|---|---|
| Inicio, Mi cuenta, contraseña propia y salir | Acceso básico de toda cuenta activa | Sí | Siempre |
| Marcar a la hora del servidor por QR o RUT | `asistencia.marcar` | Sí | Sí |
| Consultar faltantes | `asistencia.faltantes` | Sí | Sí |
| Registrar con fecha u hora elegida | `asistencia.extraordinaria` | No | Sí |
| Ver listado y ficha operativa | `personas.ver` | Sí | Sí |
| Crear trabajadores | `personas.crear` | Sí | Sí |
| Consultar datos bancarios, previsionales, salud, domicilio y contacto | `personas.datos_privados` | No | Sí |
| Descargar e imprimir QR | `personas.credenciales` | Sí | Sí |
| Editar datos, gestionar bajas, importar, asignar turnos | `personas.editar`, `personas.estado`, `personas.importar`, `personas.turnos` | No | Sí |
| Consultar historial | `historial.ver` | Sí | Sí |
| Exportar, corregir, anular | `historial.exportar`, `historial.corregir`, `historial.anular` | No | Sí |
| Consultar horarios de turnos | `turnos.ver` | Sí | Sí |
| Crear, copiar, editar y cambiar estado de turnos | `turnos.gestionar` | No | Sí |
| Editar empresas, usuarios y roles, configurar el sistema, reportes programados, respaldos y auditoría global | Controles de Administración | No | Reservado |

La reserva de funciones globales es una decisión propuesta para evitar que un rol delegado pueda concederse más acceso o descargar toda la instalación. Los nuevos permisos operativos empiezan desmarcados en roles personalizados. Un rol de ejemplo con solo `historial.ver` y `historial.exportar` puede entregar el Excel de sus empresas. **No crearlo automáticamente.**

### Implementación del servidor

1. Crear `roles` con ID, clave estable única, nombre único, descripción opcional e indicador de sistema. Crear `rol_permisos` con combinación única de rol y clave. Mantener en código un catálogo único con etiqueta, grupo y requisitos. Sembrar los dos registros iniciales mediante migración también en producción. No depender de `DemoSeeder`.
2. Añadir `usuarios.rol_id` y relacionar `admin` y `coordinador` según `tipo_usuario`. Conservar `usuarios.usuario` como clave de texto y autor histórico. Detectar valores desconocidos antes del cambio y detener la migración con diagnóstico. No elevar privilegios. Comprobar que todos tienen rol antes de exigir la relación. Mantener la columna antigua hasta cerrar el período de reversión.
3. Añadir alcance explícito «Todas las empresas» o «Solo las seleccionadas» con tabla `empresa_usuario`. Mantener acceso global para cuentas existentes al migrar. Administración es global. En acceso limitado exigir al menos una empresa al guardar. Una lista vacía nunca da acceso global. Las nuevas empresas entran solo en el alcance global.
4. Sustituir gradualmente `CheckRole`, `role:admin`, `isAdmin()` y `$admin` por Gates y Policies de Laravel compartidos por rutas, controladores y Blade. Mantener una única comprobación del rol de sistema para las funciones reservadas. Denegar permisos desconocidos. No confiar en controles ocultos ni en campos de empresa enviados por el navegador.
5. Aplicar el alcance antes de consultar fichas, indicadores, últimas marcas, faltantes, historial, filtros, totales, Excel e impresiones. Usar la empresa de la jornada para el pasado y la asignación vigente para operar. Comprobar origen y destino en traslados y copias. Autorizar individualmente los elementos de cada lote.
6. Reemplazar la devolución completa de `getTrabajador()` por campos permitidos. Separar la vista básica de los campos privados, las últimas jornadas y los cambios futuros. No cargar información que el rol no pueda ver, incluso en JSON o diálogos ocultos. Permitir elegir empresa y turno al crear una persona sin dar acceso a su administración.
7. Definir dependencias visibles. Exportar, corregir o anular requiere consultar historial. Las acciones de personas requieren su consulta. Gestionar turnos requiere verlos. Registrar extraordinarias requiere marcar. Importar columnas privadas requiere acceso a esos datos. Validar también al guardar en servidor. Un rol que solo marca recibe la confirmación mínima, sin historial general ni directorio de personal.

**Aceptación.** Pruebas parametrizadas por ruta y permiso para invitado, Administración, Coordinador y roles limitados. Comprobar HTML, JSON, descargas y acciones directas. Un rol sin permiso recibe denegación sin cambios. Una cuenta restringida a A no obtiene datos ni totales de B, aunque cambie un filtro o se traslade un trabajador. Probar específicamente Inicio, ficha, registros recientes, Excel y turnos excepcionales.

## 2B · Usuarios y editor de roles

**Interfaz.** En Más → Usuarios, abrir «Cuentas» y dejar «Roles y permisos» como segunda pestaña. Crear un coordinador requiere solo nombre, usuario y entrega de acceso. Preseleccionar Coordinador y mostrar el alcance de empresas antes de guardar. Para crear una cuenta de Administración pedir confirmación explícita.

**Orden interno.** Habilitar el acceso a Usuarios desde Mi cuenta hasta incorporar Más en la entrega 5. En esta entrega crear el estado activo, último ingreso y el control de cuentas inactivas en cada petición. En la entrega 3 completar el acceso temporal, la recuperación y el cierre remoto antes de habilitar el módulo en producción. No mostrar controles pendientes.

- **Cuentas.** Buscar por nombre o usuario, filtrar por estado y mostrar rol, alcance y último ingreso. Permitir crear, editar nombre, cambiar rol o empresas, desactivar, reactivar, restablecer acceso y cerrar sesiones. Mantener inmutable el nombre de usuario que identifica registros. Unificar validaciones en web y [comando de alta](../app/Console/Commands/CrearUsuarioCommand.php), incluido el límite real de 100 caracteres para el nombre.
- **Nuevo rol.** Elegir «Desde cero» o «Duplicar rol». Solicitar nombre y descripción opcional. Agrupar casillas por Marcar, Personas, Historial y Turnos. Al duplicar Administración copiar solo acciones delegables, claramente indicadas. Mostrar los requisitos que se activarán y pedir confirmación al quitar permisos dependientes. No mantener vínculos con el rol de origen.
- **Guardar.** Validar nombre único sin diferencias de espacios o mayúsculas, claves reconocidas y al menos una acción útil. Mostrar «Podrá…» con los permisos efectivos. Al editar, mostrar las cuentas afectadas y confirmar la lista de cambios. Al eliminar un rol personalizado asignado, exigir reasignación previa, incluidas cuentas inactivas. Registrar actor y cambios.
- **Evitar bloqueos.** Impedir autoasignación de otro rol, autodesactivación y quitar al último administrador activo. Proteger la regla dentro de una transacción con bloqueo común, también con cambios simultáneos. No permitir que las peticiones modifiquen el carácter protegido del rol. Aplicar cambios de permisos en la siguiente petición, sin depender de volver a iniciar sesión.
- **Prueba de recorrido.** Crear dos coordinadores. Duplicar Coordinador, llamarlo «Recepción», quitar creación de personas y consulta de historial, asignarlo a uno y comprobar que el otro conserva su acceso. Crear desde cero «Informes» para una empresa, descargar su Excel y confirmar que no puede corregir. Quitar exportación con la sesión abierta, comprobar el cambio y luego reasignar y eliminar el rol. Estos ejemplos son solo datos de prueba.

**Aceptación.** Una instalación limpia muestra dos roles. Una actualización conserva todas las cuentas y autorías. Los recorridos anteriores se completan sin consola. Las dos cuentas de coordinación pueden operar simultáneamente. Ningún rol personalizado puede modificar cuentas, roles ni su propio alcance.

## 3 · Acceso, recuperación y dispositivos

**Puntos de partida.** [LoginController](../app/Http/Controllers/Auth/LoginController.php), [Mi cuenta](../resources/views/cuenta.blade.php), [bootstrap/app.php](../bootstrap/app.php), [config/auth.php](../config/auth.php) y [Usuario](../app/Models/Usuario.php).

- Separar inicio de sesión, contraseña propia y restablecimiento administrativo. En Mi cuenta mostrar nombre, usuario, rol real y contraseña propia para todos. Verificar la clave actual. Mover el selector «De quién» a la acción específica de cada cuenta en Usuarios.
- Reutilizar estado activo y último ingreso. Añadir correo individual único y verificado para recuperación, obligación de cambiar contraseña y versión de sesión. Reservar la verificación real de Administración para 8B. Permitir a un coordinador sin correo recibir una clave temporal de un solo uso, con vencimiento y cambio obligatorio. No enviar claves permanentes por correo.
- Implementar «Olvidé mi contraseña» con el proveedor de `Usuario`, enlace temporal de un solo uso, respuesta neutra y límites de intentos. Confirmar cambios de correo. Antes de deshabilitar la recuperación anterior, verificar el nuevo canal. Para instalaciones sin correo funcional, documentar recuperación por otro administrador y el procedimiento técnico excepcional.
- Restablecer la protección CSRF de cierre de sesión y cambio de contraseña, actualizar los formularios y peticiones JavaScript, limitar intentos de acceso y renovar sesión al ingresar. Revalidar estado y versión en cada petición, incluido «Recordarme». Revocar sesiones y token persistente al desactivar, restablecer o cerrar dispositivos. Al cambiar la clave propia conservar solo la sesión actual renovada.
- Probar el controlador de sesiones por archivos de la instalación. Si se usa el de base de datos, adaptar `sessions.user_id` al identificador textual mediante migración. Revisar la duración de sesión y el comportamiento del lector cuando vence. Auditar altas, recuperaciones, cambios y cierre remoto sin guardar secretos.

**Aceptación.** Simular el envío con las herramientas de prueba de Laravel y usar el enlace capturado para comprobar la recuperación del único administrador. Hasta 8B, no ofrecer recuperación por correo en entornos sin transporte configurado. Probar enlace usado y vencido, cambio obligatorio, dos teléfonos, sesión recordada y cuenta desactivada. Probar CSRF con middleware activo. Una sesión revocada no registra marcas ni revive al reactivar la cuenta.

## 4 · Respaldos automáticos y recuperación

1. Preparar el ensayo con almacenamiento de prueba y alertas en pantalla. Verificar las capacidades reales al subir en 8B. Revisar en el hosting de destino, tamaño, cuotas, motor MySQL, herramientas de copia, almacenamiento externo y posibilidad de programar tareas. Elegir un mecanismo compatible, propio o del proveedor, con resultado comprobable. Documentar la alternativa si el alojamiento no admite las herramientas previstas.
2. Preparar una copia consistente de la base y archivos necesarios, incluido el logo. Separar la custodia de secretos y claves de recuperación. No incluir temporales, cachés ni QR regenerables. Cifrar, guardar fuera del directorio público y replicar fuera del servidor. Verificar integridad y disponibilidad antes de declarar éxito.
3. Programar una copia diaria a las 03:00 de Santiago como valor inicial. Conservar inicialmente 7 copias diarias con retención ajustable a la capacidad contratada. No eliminar la última copia válida si falla la siguiente. Evitar solapamientos. Registrar inicio, resultado, tamaño, ubicación interna y motivo resumido de fallo.
4. En Más → Respaldos mostrar última copia comprobada, próxima ejecución, historial, «Crear ahora» y descarga protegida con reconfirmación de identidad. Alertar ante fallos o copia vencida. Vigilar la ausencia de ejecución desde fuera del propio planificador. Nunca mostrar «Protegido» por el solo hecho de estar configurado.
5. Redactar guía de restauración en entorno aislado. Verificar usuarios, permisos, jornadas, marcas, correcciones, configuración, archivos y exportaciones. Desactivar envíos reales durante el ensayo. Medir duración y registrar fecha del último ensayo. Mantener la recuperación total fuera de los controles diarios.

**Aceptación.** Crear una copia, modificar datos ficticios y restaurarla en otro entorno. Comparar las cifras de la entrega 0. Simular falta de espacio, destino inaccesible y tarea omitida. La alerta se detecta, la copia previa permanece íntegra y un coordinador no puede descargarla.

## 5 · Primer ingreso, configuración y experiencia móvil

- **Navegación.** En móvil conservar Inicio, Marcar, Personas e Historial cuando estén permitidos. Usar Más para Turnos, Empresas, Usuarios, Reportes automáticos, Respaldos, Configuración, Actividad, Ayuda y Mi cuenta. Si solo hay opciones personales, llamar al último acceso «Cuenta». Máximo cinco elementos, sin espacios vacíos. En escritorio conservar accesos visibles a tareas frecuentes y agrupar el resto. Mantener enlaces existentes cuando sean válidos.
- **Inicio.** Conservar Marcar como acción principal para quien tenga permiso. Mostrar solo indicadores y pendientes autorizados. Ofrecer una acción principal útil para un rol de consulta. Si faltan datos, explicar el siguiente paso con un botón permitido. En errores, conservar los campos y ofrecer una solución o indicar a quién acudir.
- **Primera vez.** Mostrar a Administración una lista reanudable que detecta pasos ya completados. Confirmar acceso, crear empresa, revisar turnos Día y Noche, importar o crear personas, generar credenciales, agregar coordinadores y comprobar respaldo. Incorporar la verificación de correo y el paso opcional de reportes en 8B. Permitir omitir pasos opcionales y retomar desde Ayuda. No bloquear el marcaje por tener la guía pendiente.
- **Ajustes.** Centralizar nombre, logo validado, correo de avisos (activar en 8B), duración de sesión, opción «Recordarme» y sonido por dispositivo. Conservar valores actuales al migrar. Mantener credenciales de correo, almacenamiento y base fuera de la interfaz. Diferenciar correo de avisos, recuperación individual y destinatarios de informes.
- **Ayuda.** Instrucciones breves sobre cámara, RUT, sesión vencida, entrada sin confirmar, corrección de salida, importación, contraseña y temporada. Mostrar «Sin conexión» y el último resultado confirmado. Si la petición queda incierta, consultar el resultado antes de reenviar. Incorporar identificador de operación para reintentos sin duplicados, además de las reglas existentes de jornada.

**Aceptación.** En una instalación nueva un administrador completa el primer marcaje siguiendo la guía y puede retomarla tras salir. Un coordinador abre Marcar con un toque. Un usuario de informes ve su tarea principal y su cuenta. Verificar textos largos, teclado, foco, contraste, etiquetas, mensajes perceptibles sin sonido y navegación desde 360 px hasta escritorio.

## 6 · Exportación manual sin correo

- Verificar que Historial → Exportar Excel respeta los filtros, permisos, empresas, totales y fechas de jornadas nocturnas. Reutilizar [ReporteAsistencia](../app/Asistencia/ReporteAsistencia.php). Medir tiempo, memoria y peso con datos de una temporada ficticia.
- Mantener las pruebas del comando existente con correo simulado. Todavía no construir la programación de reportes ni pedir credenciales del proveedor.

**Aceptación.** Descargar y abrir el Excel sin SMTP ni cron. Cotejar las filas con Historial y confirmar que el proceso no envía mensajes.

## 7 · Trabajo de temporada y marcaje en terreno

### 7A · Empresas, turnos y personas

- Permitir corregir nombres de empresas sin duplicados. Mostrar personas activas, turnos y jornadas abiertas antes de una desactivación. Mantener las reglas de la entrega 1. Conservar el identificador y documentar que el nombre corregido se muestra también en consultas pasadas.
- En traslados entre empresas exigir un turno válido de destino. Resolver jornadas abiertas y advertir sobre excepciones futuras incompatibles. Mantener en cada jornada su empresa, turno y horario originales. Comprobar que una corrección histórica sigue usando esos datos.
- Corregir el enlace de faltantes en [Inicio](../resources/views/inicio.blade.php). Pasar empresa, turno efectivo y fecha de jornada. Usar la misma selección en tablero, Personas y modal de faltantes. Probar dos turnos simultáneos y un cambio puntual después de medianoche.
- Agregar filtros por empresa, turno, estado y búsqueda. En Historial ofrecer mes, año y temporada entendida inicialmente como rango de fechas guardado. Comenzar otra temporada conserva las anteriores. Evitar exigir la creación de temporadas para poder marcar.
- Al seleccionar personas, ofrecer solo acciones permitidas para cambiar turno habitual o por fecha, desactivar e imprimir credenciales. Previsualizar alcance, cantidad y conflictos. Revalidar permisos y estado al confirmar. Para cambios de datos aplicar todo el lote en una transacción o devolver los errores sin cambios. Distinguir página visible y selección total.
- Ampliar [ImportarPersonas](../app/Personas/ImportarPersonas.php) conservando sus validaciones. Distinguir nuevas, existentes, inactivas, repetidas en el archivo y filas inválidas. Mostrar fila, causa y cómo corregirla. Permitir confirmar altas válidas y reactivaciones por separado, sin reactivar ni sobrescribir datos automáticamente.

### 7B · Credenciales y continuidad operativa

- Reutilizar la ruta autenticada que ya genera el PNG al vuelo. Retirar la escritura en `public/qrcodes` y las referencias a archivos públicos. Inventariar y retirar copias públicas de cada despliegue tras verificar compatibilidad. Excluir nuevas imágenes de Git y revisar las ya versionadas con el responsable. No reescribir el historial del repositorio como parte de esta limpieza.
- Conservar la lectura de credenciales impresas con RUT. Ofrecer impresión múltiple en una hoja, con nombre, empresa y QR legibles. Incluir localmente la versión comprobada de jsQR con su licencia. Diferenciar error del lector, falta de permiso de cámara y falta de conexión. Mantener marcaje por RUT cuando el servidor esté disponible.
- Verificar la confirmación de la entrega 5 con red lenta y dos dispositivos. Al perder conexión, conservar el aviso de operación incierta hasta comprobarla. No presentar una marca pendiente como exitosa.

**Aceptación.** Con 80 personas ficticias, importar, resolver duplicados, asignar turnos e imprimir en lote. Marcar con una credencial anterior y una nueva. Dar de baja a 50 sin perder reportes. Confirmar que los faltantes coinciden con la lista exacta y que un lote con otra empresa se rechaza sin cambios.

## 8 · Auditoría, mantenimiento y ensayo previo

1. **Actividad.** Mostrar a Administración una cronología filtrable por fecha, usuario, empresa y acción. Incluir roles, cuentas, bajas, traslados, importaciones, configuración, exportaciones, respaldos y, desde 8B, reportes automáticos. Vincular las marcas manuales, anulaciones y correcciones a sus registros originales. Mantenerla de solo lectura y limitar datos sensibles.
2. **Limpieza.** Revisar referencias y retirar archivos vacíos `php` y `prepareBindings($bindings)`, comando programado `inspire`, comentarios obsoletos y pruebas genéricas sin valor. Examinar `welcome`, `trabaja`, postulaciones, `styles6.css`, `carousel.js`, `form.js`, `modal.js` y tabla `users`. Conservar lo que tenga consumidores o un uso futuro confirmado. No borrar migraciones aplicadas ni datos. Separar limpiezas funcionales de cambios de formato.
3. **Código.** Extraer validaciones compartidas y acciones de negocio extensas de los controladores. Reutilizar componentes Blade, estilos, mensajes y llamadas JavaScript. Revisar consultas repetidas y paginar listados grandes sin romper búsquedas o selección. Mantener los servicios de jornadas y turnos. Retirar comprobaciones antiguas de roles cuando todas las rutas tengan cobertura.
4. **Documentación.** Sustituir el README genérico por instalación nueva, actualización, pruebas, operación diaria y diagnóstico. Actualizar la [guía de despliegue](despliegue-etapa-1.md) para distinguir una instalación vacía de una actualización. Incluir configuración del hosting, comprobaciones de correo y planificador, recuperación, restauración, manejo de QR anteriores y responsables de alertas.
5. **Ensayo previo.** Ejecutar la suite completa con SQLite y las pruebas de migración, restricciones y concurrencia en MySQL aislado. Probar instalación limpia y actualización. Validar escritorio, Android e iPhone por HTTPS, cámara real, permisos denegados, pérdida de red, sesión vencida, impresión y Excel. Registrar lo no verificado. Comprobar que el proceso de actualización no reactiva usuarios ni reinicia preferencias.

## 8A · Marcaje y revisión móvil previa a la subida

- Mantener separados el teclado y el lector. Probar permisos tardíos, consulta de faltantes, estado sin conexión, recuperación de una operación incierta y cambio de sesión.
- Conservar el último resultado confirmado y la navegación a las funciones autorizadas. Revisar filtros, cuentas, roles y horas de acceso en Santiago.
- Consultar [resultados y pasos de prueba en teléfonos](revision-8a.md) antes de pasar al alojamiento.

## 8B · Última entrega al subir a cPanelHost

**Inicio de esta etapa.** Esperar a que el responsable indique que comienza la subida. Hasta entonces detener la ejecución del plan principal tras la entrega 8A. No modificar cPanel ni enviar correos por el solo hecho de leer el plan.

**Referencia del alojamiento.** El [plan Alta Performance de 5 GB](https://www.cpanelhost.cl/hosting-5gb-alta-performance) coincide con el presupuesto aproximado. Comprobar en la cuenta contratada las [características y cuotas](https://www.cpanelhost.cl/planes-hosting), disponibilidad e intervalo de cron, versión de PHP para consola, límite de adjuntos y almacenamiento. Distinguir las casillas incluidas, el límite de envío por hora y la frecuencia de los reportes que decide la aplicación.

### 8B.1 · Implementar los reportes con envío inicialmente desactivado

> **Implementado con un alcance más simple.** Hay un único envío diario, con destino y hora configurables, que incluye solo las jornadas nuevas o corregidas. No se hicieron las programaciones semanal y mensual. Lo que sigue es el plan original y se conserva como referencia.

- Revisar [planificador](../routes/console.php), [comando de envío](../app/Console/Commands/SendScheduledReport.php), [configuración de correo](../config/mail.php) y [ScheduledReportConfig](../app/Models/ScheduledReportConfig.php). Actualmente se solicita el Excel completo a las 06:00 de Santiago si el planificador está funcionando. La tabla de configuración solo tiene ID y fechas.
- Sustituir la tarea fija por una única comprobación de envíos pendientes. Ampliar la tabla con frecuencia, hora local, destinatarios y activación. Permitir una programación diaria y una mensual independientes, y una semanal opcional. Cada una se puede pausar sin afectar las demás. Solo Administración puede cambiar estas opciones en Más → Reportes automáticos.
- Empezar con todos los envíos desactivados. Quitar el destinatario predeterminado del código. En actualizaciones, proponer como borrador únicamente el destino configurado explícitamente en `REPORTE_DESTINO`, sin heredar direcciones de ejemplo. Mostrar el cambio del histórico completo al período elegido y pedir confirmación. No ejecutar el comando antiguo de la guía de despliegue contra datos reales.
- Proponer a las 06:00 la jornada anterior, el lunes la semana anterior completa y el día 1 el mes anterior. Mostrar fechas exactas y próxima ejecución en hora de Santiago. Usar la fecha de jornada, esperar al cierre de la última ventana nocturna y señalar incidencias pendientes sin bloquear el reporte indefinidamente. Mantener el histórico completo como descarga manual.
- Registrar por programación, período y destinatario los intentos y resultados. Evitar duplicados con bloqueo y clave única, reintentar solo fallos transitorios confirmados y permitir reenvío manual explícito. Si el resultado es incierto, indicar «Por verificar». Distinguir aceptación SMTP de recepción en bandeja. Borrar temporales aun con errores. Si el adjunto excede el límite, informar y ofrecer descarga autenticada en Historial.
- Probar con correo simulado antes de conectar el servidor. Cubrir horarios coincidentes, cambio de mes y de hora local, turno nocturno, fallos parciales, pausa, reenvío, concurrencia e interrupción de cron. Comparar cada Excel con la descarga manual.

### 8B.2 · Conectar el alojamiento una sola vez

1. Crear una casilla emisora del dominio, por ejemplo `asistencia@tuempresa.cl`. Usar los datos exactos de conexión segura indicados en cPanel. Configurar en el entorno privado del servidor `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME`, `MAIL_USERNAME`, `MAIL_PASSWORD` y `MAIL_FROM_ADDRESS`. El nombre del remitente es siempre AGROPLUS RM. Revisar `MAIL_URL` y la caché de configuración. Mantener credenciales fuera del repositorio, la interfaz y los registros.
2. Verificar dominio y URL HTTPS para enlaces. Probar primero un mensaje sin datos personales a una casilla autorizada. Confirmar recepción, remitente y carpeta de spam. Verificar recuperación de contraseña, correo de administración y aviso de fallo de respaldo por separado. Poder pausar los reportes sin desactivar la recuperación de cuentas.
3. Comprobar si ya existe una tarea cron. Usar una sola entrada para [el planificador de Laravel](https://laravel.com/docs/12.x/scheduling), idealmente cada minuto si el proveedor lo permite, con rutas absolutas al PHP correcto y al archivo `artisan`, seguido de `schedule:run`. Si el intervalo permitido es mayor, comprobar tareas vencidas desde la última ejecución. No llamar directamente al comando de correo desde cron. Verificar que los respaldos también se ejecutan.
4. Ofrecer «Enviar prueba» con un Excel ficticio. Confirmar la recepción y abrir el archivo. Solo después de revisar destinatarios, contenido y frecuencias, activar las programaciones elegidas. Mostrar último resultado, próxima ejecución y alertas visibles en la aplicación aunque falle el correo.
5. Registrar una ejecución programada de prueba con datos ficticios y verificar que no se duplica. Si falla, pausar únicamente el envío afectado, conservar la exportación manual y el resto del planificador. Documentar en la guía de despliegue los pasos comprobados con el proveedor y retirar las instrucciones antiguas incompatibles.

### Casos obligatorios antes de entregar

| Caso | Evidencia de aceptación |
|---|---|
| Comienzo sin soporte | Alguien que no instaló el sistema configura su empresa, equipo, primer turno y primer marcaje usando la guía. |
| Delegación | Dos coordinadores simultáneos y un rol creado por el cliente operan con permisos distintos. Los accesos directos también respetan los límites. |
| Recuperación | El administrador recupera el acceso y revoca un teléfono. Queda un administrador activo incluso ante cambios simultáneos. |
| Temporada | Baja y reingreso conservan fechas, historial y totales. Los inactivos no figuran como faltantes. |
| Jornada nocturna | Los indicadores, marcajes, horas extra y Excel corresponden a la misma jornada al pasar medianoche. |
| Automatización | Se observa un ciclo real de programación en ensayo, una alerta de fallo y una restauración comprobada. |
| Sencillez | Los controles no permitidos desaparecen, el menú móvil tiene hasta cinco elementos y las tareas diarias no requieren abrir Configuración. |

**Publicación y reversión.** Hacer una copia comprobada, registrar la versión, acordar una ventana sin marcajes para los cambios incompatibles y pausar trabajos programados. Aplicar migraciones, verificar recuentos y probar accesos y tareas antes de reabrir. Si falla una comprobación, mantener el acceso operativo cerrado hasta corregirla. Una versión antigua que solo entiende dos roles no debe recibir usuarios personalizados. Revertir código únicamente con esquema y permisos compatibles. Si ya entraron marcas nuevas, preservar y reconciliar esos datos antes de restaurar. Confirmar una sola programación activa y vigilar el primer día completo.

## 9 · Ampliaciones posteriores e independientes

| Entrega | Activarla cuando… | Alcance y prueba mínima |
|---|---|---|
| 9A · Ausencias y días libres | El cliente necesite distinguir causas de inasistencia. | Añadir permiso de gestión, fechas y tipos de permiso, licencia, vacaciones y descanso. Distinguir ausencia sin justificar. Evitar solapamientos y detalles médicos innecesarios. Probar un permiso parcial de temporada y su reflejo en faltantes e informes. |
| 9B · QR revocables | Se necesite invalidar credenciales extraviadas. | Emitir identificador individual revocable. Migrar por persona, advertir cuándo deja de valer el QR antiguo y mantener el ingreso manual autorizado. Probar pérdida, reimpresión, revocación y transición. |
| 9C · Marcaje sin conexión | La operación demuestre cortes frecuentes y se acuerde cómo resolver horarios dudosos. | Diseñar primero almacenamiento local mínimo, identificación de dispositivo, hora del evento y de recepción, cola visible, sincronización idempotente, conflictos entre teléfonos y cuentas revocadas. Probar jornada nocturna, reloj incorrecto, cierre del navegador y duplicados. Mostrar pendiente hasta confirmación del servidor. |

## Instrucción inicial para GPT Sol

> Lee este plan y las instrucciones del repositorio. Ejecuta las entregas pendientes de la tabla hasta la 8A inclusive, de forma consecutiva, sin esperar confirmaciones entre ellas. Verifica sus dependencias, conserva los datos y cambios existentes y usa bases aisladas. Implementa las tareas y sus pruebas, actualiza la documentación y comunica resultados, pendientes y reversión. Si una comprobación requiere un dispositivo o servicio que no tienes, deja constancia sin marcarla como aprobada. Separa los cambios por entrega. Al terminar la entrega 8A, espera la indicación de subida a cPanelHost antes de comenzar 8B.
