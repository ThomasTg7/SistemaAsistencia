# Decisiones de implementación

- El esquema y las pruebas se comprueban en SQLite y en una instancia de MariaDB creada expresamente para el ensayo. Así se conserva la información local existente. No se usa el servidor del cliente.
- Los permisos operativos son delegables por rol. La gestión global y el control de cuentas quedan reservados a Administración. Cada usuario limitado tiene un alcance explícito de empresas.
- Hasta la subida se usa correo simulado. Se comprobará la entrega física y el cron en 8B. El respaldo local tendrá siete copias diarias por defecto.
