# Etapa 1: jornadas, turnos y base técnica

Fecha: 2026-12-22. Estado: aprobado.

## Objetivo

Un contratista trabaja con una o más empresas (packings). En cada empresa define sus turnos y registra la asistencia de sus trabajadores con QR o RUT. El sistema debe manejar sin casos especiales los turnos que terminan al día siguiente y las horas extra que se marcan con una sola pasada.

Se cumple el objetivo si todos los casos de la sección "Casos de aceptación" dan el resultado indicado, y si el historial actual se conserva.

## Alcance

Incluye:

- Modelo nuevo de turnos y jornadas, con reemplazo completo de la lógica actual.
- Pantallas de configuración de turnos y de marcaje, funcionales en móvil y PC.
- Adaptación de historial, tabla de asistencias, faltantes, Excel y reporte diario.
- Conversión de los registros actuales.
- Migraciones faltantes, tests y tres correcciones: vista de login en Linux, filas del Excel y secretos en `.env.example`.

No incluye (etapas siguientes, en este orden): rediseño visual completo, trabajadores e importación Excel, postulaciones, remuneraciones.

## Supuestos

- Cada instalación pertenece a un solo contratista, con varias empresas.
- La zona horaria es `America/Santiago`.
- Los valores iniciales son 30 minutos de tolerancia y 10 minutos de margen para completar una hora extra. Ambos se editan por turno.

## Reglas de negocio

### Turno

Se configura con nombre, entrada, salida y "extras hasta" (opcional). En "Avanzado": tolerancia y margen.

- Si la salida es menor que la entrada, corresponde al día siguiente. Entrada y salida iguales no se permiten.
- "Extras hasta" es la primera ocurrencia de esa hora después de la salida.
- Las extras comienzan siempre en la salida del turno. No se configura ese dato.
- Desde la entrada menos la tolerancia hasta el último límite más la tolerancia debe haber menos de 24 horas. Así un turno nunca se cruza consigo mismo al día siguiente.

### Ventanas

| Marca | Desde | Hasta |
|---|---|---|
| Ingreso y Salida | entrada − tolerancia | salida + tolerancia |
| Extra | salida − tolerancia | extras hasta + tolerancia |

Los límites están incluidos.

### Orden

1. Ingreso, luego Salida, luego Extra. Una de cada una por jornada.
2. Ingreso y Salida valen en cualquier momento de su ventana, incluso ambos al final.
3. Salida sin Ingreso se rechaza.
4. Extra sin Ingreso se rechaza.
5. Extra sin Salida se acepta. Se crea una Salida automática a la hora de fin del turno, identificada como automática.
6. Una marca repetida se rechaza e informa la hora de la anterior.
7. Excepción a la regla 6: si la Extra anterior dio 0 horas, una nueva Extra la reemplaza. Esto cubre a quien pulsó Extra demasiado pronto. Si la nueva da 1 hora o más, se quita "por revisar".
8. Una Salida marcada por la persona reemplaza a la automática solo si la Extra dio 0 horas. Esto cubre a quien pulsó Extra queriendo marcar Salida.
9. En registros manuales y correcciones, la hora de Salida no puede ser anterior a la de Ingreso.

### Horas extra

`minutos = menor(marca, extras hasta) − salida del turno`

`horas = parte entera de (minutos + margen) / 60`, nunca menor que 0.

Se calculan desde la salida programada, no desde la hora en que se marcó Salida. Si el resultado es 0, la jornada queda "por revisar".

### Jornada completa

Ingreso más Salida cuentan como jornada completa. Un ingreso tardío no descuenta; la hora real queda visible.

### Fecha

La jornada lleva la fecha en que comienza el turno. Una marca del martes a las 02:55 pertenece a la noche del lunes.

### A qué jornada pertenece una marca

1. Se revisan las fechas de ayer y hoy. Para cada una se usa el cambio puntual de turno, si existe, o el turno habitual.
2. Si la jornada ya existe, se usan los horarios guardados en ella, no los actuales del turno.
3. Son candidatas las jornadas cuya ventana para ese tipo de marca contiene la hora actual.
4. Si hay dos candidatas, Ingreso va a la más reciente sin Ingreso. Salida y Extra van a la más antigua que tenga Ingreso y no tenga esa marca.

## Datos

Las fechas con hora se guardan en UTC y se muestran en hora chilena. Es necesario porque el cambio de hora ocurre a medianoche, en pleno turno noche.

**`turnos`**: `empresa_id`, `nombre`, `hora_entrada`, `hora_salida`, `extras_hasta` (opcional), `tolerancia_min`, `margen_extra_min`, `activo`. Nombre único por empresa.

**`trabajadores.turno_id`**: turno habitual. La columna `turno` actual se conserva durante la transición.

**`cambios_turno`**: `trabajador_id`, `fecha`, `turno_id`. Uno por trabajador y fecha.

**`jornadas`**:
- `trabajador_id`, `empresa_id`, `turno_id`, `fecha`. Única por trabajador, fecha y turno.
- Copia de horarios: `inicio_programado`, `fin_programado`, `extras_hasta`, `tolerancia_min`, `margen_extra_min`.
- Resultado: `ingreso_at`, `salida_at`, `salida_automatica`, `extra_at`, `horas_extra`.
- Revisión: `por_revisar`, `nota`.

La copia de horarios evita que editar un turno altere jornadas pasadas o en curso.

**`marcas`**: evento original: `jornada_id`, `trabajador_id`, `tipo`, `marcada_at`, `origen` (qr, rut, manual, automática, importada), `usuario`. No se edita ni se borra desde la pantalla de correcciones.

**`correcciones`**: `jornada_id`, campo, valor anterior, valor nuevo, motivo, usuario y fecha.

El estado visible se calcula: *en curso*, *completa*, *incompleta* (ventana cerrada sin Salida) o *por revisar*. Quien no tiene jornada aparece como *faltante*.

## Componentes

| Componente | Responsabilidad |
|---|---|
| `VentanaTurno` | Convierte turno y fecha en ventanas concretas. Sin base de datos. |
| `CalculadoraExtras` | Calcula horas extra. Sin base de datos. |
| `RegistrarMarca` | Elige jornada, valida ventana y orden, y guarda. Lo usan QR, RUT y registro manual. |
| `CorregirJornada` | Cambia horas con motivo, recalcula y deja rastro. |
| `ReporteAsistencia` | Consulta única para historial, Excel y correo diario. Reemplaza el código hoy duplicado. |

`RegistrarMarca` trabaja en una transacción con bloqueo del trabajador, para que dos lecturas simultáneas no creen marcas dobles.

## Pantallas

**Configuración de turnos.** Tarjetas por empresa. Formulario de cuatro datos con vista previa: "Entra lunes 17:00, sale martes 01:00, extras hasta martes 03:00". Permite copiar turnos de otra empresa. Un turno con jornadas se desactiva, no se borra.

**Marcaje.** Tres botones: Ingreso, Salida, Extra. Queda fijo el último elegido. El resultado se muestra con color y sonido y desaparece solo; no exige pulsar "Aceptar". La cámara queda lista para la persona siguiente.

**Registro manual (administrador).** Usa las mismas reglas. Fuera de ventana exige confirmar y escribir un motivo.

**Historial y tabla.** Una fila por jornada, con filtro por empresa, turno, fecha y estado.

## Mensajes

| Situación | Mensaje |
|---|---|
| Fuera de ventana | "Fuera de horario. Salida permitida de 16:30 a 01:30." |
| Falta Ingreso | "Falta marcar ingreso." |
| Repetida | "Ya marcó ingreso a las 17:05." |
| Turno sin extras | "Este turno no tiene horas extra." |
| Sin turno | "Trabajador sin turno asignado." |
| Salida automática | "Extra registrada: 2 horas. Salida completada a las 01:00." |

Los errores internos se registran en el log y muestran un mensaje general, sin detalles técnicos.

## Conversión de datos actuales

Comando con modo simulación, que solo informa cantidades y casos dudosos. Se puede repetir sin duplicar.

1. Requiere un respaldo previo de la base.
2. `configuracion_turnos` pasa a `turnos`. Un fin de extras `00:00:00` equivale hoy a "vacío": se convierte en "sin extras" y se informa.
3. Las marcas se agrupan por trabajador y fecha. Una hora anterior al inicio del turno día de la empresa corresponde al día siguiente, igual que en la lógica actual.
4. Una jornada con marcas de madrugada se asigna al turno noche. Las demás usan el turno actual del trabajador; si las horas no calzan, quedan "por revisar".
5. Marcas sin trabajador no se convierten y se listan.
6. Las horas extra antiguas se calculan desde la hora de la marca. Antes solo se contaban marcas, por lo que los totales pueden diferir.

Las tablas antiguas quedan intactas. Volver atrás consiste en usar la versión anterior del código; las marcas hechas después del cambio no pasarían solas a las tablas antiguas.

## Casos de aceptación

Turno noche Prize: 17:00 a 01:00, extras hasta 03:00, tolerancia 30, margen 10. Jornada del lunes.

| # | Caso | Resultado |
|---|---|---|
| 1 | Ingreso lun 16:29 | Rechaza |
| 2 | Ingreso lun 16:30 | Válido |
| 3 | Ingreso mar 00:50, Salida mar 00:55 | Válidos, fecha lunes |
| 4 | Ingreso mar 01:10, Salida mar 01:20 | Válidos |
| 5 | Salida mar 01:30 | Válida |
| 6 | Salida mar 01:31 | Rechaza |
| 7 | Salida sin Ingreso | Rechaza |
| 8 | Segundo Ingreso | Rechaza |
| 9 | Extra mar 01:55 | 1 hora |
| 10 | Extra mar 02:30 | 1 hora |
| 11 | Extra mar 02:55 | 2 horas |
| 12 | Extra mar 03:20 | 2 horas |
| 13 | Extra mar 03:31 | Rechaza |
| 14 | Extra mar 02:55 sin Salida | 2 horas, Salida automática mar 01:00 |
| 15 | Extra mar 02:55 sin Ingreso | Rechaza |
| 16 | Extra mar 00:45, luego Extra 02:55 | Primera 0 horas; la segunda la reemplaza con 2 |
| 16b | Extra mar 00:45 sin Salida, luego Salida mar 00:50 | Salida queda 00:50; Extra con 0 horas, por revisar |
| 17 | Ingreso mar 16:45 tras la noche del lunes | Nueva jornada, fecha martes |

Turno día Prize: 07:00 a 16:00, sin extras.

| # | Caso | Resultado |
|---|---|---|
| 18 | Ingreso 06:30, Salida 16:30 | Válidos |
| 19 | Extra 16:20 | Rechaza: turno sin extras |

También se prueban fin de mes, fin de año, las dos noches de cambio de hora, un turno 15:00 a 23:30 con extras hasta 01:30, cambio puntual de turno, edición de un turno con jornada en curso y dos lecturas simultáneas.

## Pendiente antes de programar

La base local rechazó las credenciales del `.env`, así que la estructura de `usuarios`, `empresas`, `trabajadores`, `registro_asistencias` y `configuracion_turnos` se dedujo del código. Se necesita su estructura real para escribir las migraciones faltantes. No hacen falta los datos.
