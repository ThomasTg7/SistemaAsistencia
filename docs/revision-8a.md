# Etapa 8A · Marcaje móvil y gestión

Verificación local del 26 de diciembre de 2026 sobre la rama `feature/autogestion-sistema-asistencia`. Sin cambios de esquema, migraciones, hosting ni envíos de correo.

## Uso diario

- **Marcar con RUT** apaga la cámara y mantiene a la vista **Ver quién falta** cuando la cuenta tiene permiso. **Volver al QR** limpia el campo y vuelve a solicitar la cámara. En escritorio el teclado se mantiene disponible y se pausa la cámara al comenzar a escribir. El lector ignora códigos cuando hay un diálogo abierto.
- Si la cámara está bloqueada, revisar el permiso del navegador y pulsar **Reintentar cámara**. Si no se puede usar, elegir RUT.
- Sin red, el botón de envío se desactiva y el RUT se conserva en pantalla. Si se pierde la respuesta de un envío, usar **Comprobar** cuando vuelva la red. Si no aparece la confirmación, revisar el historial o consultar a Administración antes de repetir. No se sincronizan marcas sin conexión.
- El último resultado confirmado muestra el nombre, tipo y hora, incluso sin sonido. Para volver a mostrarlo al regresar a Marcar, se guarda el identificador de operación en la sesión y se vuelve a validar el usuario y el alcance de la jornada.
- Personas mantiene búsqueda y estados a mano. **Más filtros** reúne actividad, empresa y turno. Historial muestra los filtros en uso y permite quitarlos por separado.
- Usuarios usa tabla en escritorio y tarjetas en móvil. El último ingreso se convierte desde UTC a Santiago al presentarlo. Roles, Configuración y Ayuda se organizan por secciones con dos columnas cuando hay espacio.

## Pruebas locales

| Entorno | Resultado |
|---|---|
| SQLite en memoria | 201 pruebas, 1.278 aserciones, 39,417 s |
| MariaDB 10.4.32 aislada | 201 pruebas, 1.278 aserciones, 58,356 s |
| Chrome con cámara simulada | Teclado, permiso tardío, pausa, reactivación del lector, QR repetido, pérdida de respuesta, consulta de confirmación y sesión vencida en 360 × 640 y 1366 × 768 |
| WebKit sin cámara | Alternativa por RUT, consulta de faltantes, desconexión, recuperación y sesión vencida en 390 × 844 |
| Controles de confirmación | Visibilidad y recepción de pulsaciones comprobadas también en 320 × 568 y 740 × 360 |
| Inspección de pantallas | Cuentas de Coordinación y Administración, en 390 × 844 y 1440 × 900, incluidos filtros, formularios, turnos y vista de impresión |

Durante el ensayo del filtro mensual se detectó un fallo de compilación de la plantilla de Historial. Se corrigió el bloque de Blade y se repitió el recorrido. Se actualizó la prueba de anulación para verificar la ausencia de jornadas, la conservación de marcas y los dos mensajes de lista vacía según haya o no filtros.

Para repetir las pruebas del servidor, seguir el [README](../README.md#pruebas-aisladas). Para la prueba de navegador usar una instalación local de demostración aislada en `http://127.0.0.1:8057` con los datos de `DemoSeeder`. Se necesita Node con Playwright, Chrome y WebKit disponibles. Ejecutar `node tests/Browser/marcaje.cjs`. La variable opcional `CAPTURAS_ASISTENCIA` indica el directorio de salida. El script usa una cuenta ficticia e intercepta los envíos de marca y su confirmación. Las pruebas de servidor comprueban la persistencia.

## Antes de habilitar la etapa 8B

Validar en un Android y un iPhone físicos por HTTPS. Probar una credencial impresa, una segunda credencial delante de la cámara al escribir un RUT, permiso de cámara denegado y vuelto a conceder, giro del dispositivo, sesión vencida, turno nocturno y pérdida de red durante una marca. Comparar el historial desde otro teléfono y comprobar que solo existe la marca esperada. Verificar también impresión y lectura en papel.

La simulación local no certifica esos dispositivos ni el servidor de destino. SMTP, cron del alojamiento, reportes automáticos y la etapa 9 siguen pendientes.
