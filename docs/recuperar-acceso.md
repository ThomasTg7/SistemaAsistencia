# Recuperar el acceso

## Clave temporal

En **Mi cuenta → Usuarios**, abre la cuenta de la persona y elige **Generar clave temporal**. La nueva clave cierra sus sesiones abiertas y se muestra al terminar la operación. Entrégala directamente. Sirve para un único ingreso durante 24 horas. En el primer ingreso la persona debe elegir su propia contraseña.

Si la persona ingresó con la clave temporal y cerró la sesión antes de cambiarla, genera otra desde Usuarios.

## Recuperación por correo

Cuando el servicio de correo esté conectado y comprobado, cada cuenta podrá verificar su dirección desde **Mi cuenta**. Si cambia la dirección, el canal confirmado anterior seguirá en uso hasta que confirme el nuevo. También puede quitarla con **Quitar correo** y su contraseña actual; desde entonces solo recupera el acceso con una clave temporal. El correo que recibe la asistencia no cambia. El enlace de **Olvidé mi contraseña** permite elegir una contraseña y cierra las sesiones anteriores.

Para habilitarla, seguir [Correo y tareas programadas](despliegue-etapa-1.md#correo-y-tareas-programadas) y usar `AUTH_RECUPERACION_CORREO=true`. Mientras siga en `false`, la opción no aparece.

## Acceso técnico excepcional

Si la única cuenta de Administración activa perdió el acceso y carece de correo confirmado, el responsable de la instalación puede iniciar una consola privada en el directorio del proyecto y ejecutar `php artisan usuario:recuperar nombre_de_usuario`. El comando solicita confirmación, cierra las sesiones y muestra una clave temporal en la terminal. Usa una terminal donde nadie más pueda ver su salida y entrega la clave directamente a la persona responsable de la cuenta.

## Publicación y reversión

Haz una copia comprobada antes de aplicar las migraciones de accesos. Las migraciones conservan los usuarios y sus nombres de usuario. Las cuentas existentes pasan a su rol inicial y a todas las empresas. Para un despliegue con sesiones en base de datos, verifica que `sessions.user_id` acepte el usuario textual. Para un despliegue con archivos, verifica que el proceso web pueda escribir en el directorio de sesiones.

El código anterior no interpreta cuentas inactivas, alcances limitados, roles personalizados, claves temporales ni versiones de sesión. Si necesitas volver a la versión anterior después de usar estas funciones, conserva las marcas nuevas y revisa el plan de reversión con el responsable de la base antes de reabrir el acceso.
