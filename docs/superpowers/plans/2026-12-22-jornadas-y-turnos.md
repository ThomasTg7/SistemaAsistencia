# Jornadas y turnos (etapa 1): plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Reemplazar las marcas sueltas de fecha y hora por jornadas con ventanas completas, para que turnos día y noche usen las mismas reglas.

**Architecture:** Un motor puro (`app/Asistencia`) calcula ventanas y horas extra sin tocar la base. Servicios transaccionales registran, corrigen y convierten jornadas. Controladores, Excel y correo solo llaman a esos servicios.

**Tech Stack:** PHP 8.2, Laravel 12, Blade, JavaScript sin framework, MySQL en producción, SQLite en memoria para tests, PhpSpreadsheet 5, PHPUnit 11.

**Spec:** `docs/superpowers/specs/2026-12-22-jornadas-y-turnos-design.md`

## Global Constraints

- Zona horaria de negocio: `America/Santiago`. En base, siempre UTC.
- Eloquent guarda la hora tal como viene, sin convertirla. Toda columna de fecha con hora usa el cast `FechaHoraChile` (Task 3).
- Valores iniciales: tolerancia 30 min, margen de hora extra 10 min.
- Límites de ventana incluidos. Precisión de minutos: los segundos de la marca se guardan, pero se ignoran al comparar y calcular.
- Mensajes al usuario: texto exacto de la tabla "Mensajes" del diseño.
- Sin dependencias nuevas de Composer ni npm.
- En JavaScript, los datos se insertan con `textContent`, nunca con `innerHTML`.
- Trabajo en la rama `etapa-1-jornadas`, con commits locales. Sin push ni despliegue hasta terminar la Task 10: entre medio la app queda a medio migrar.
- Ningún test ni comando de desarrollo toca la base MySQL real.

## Review Focus

1. RUT escrito con puntos o `k` minúscula (`12.345.678-k`): debe encontrar al trabajador. (Task 4)
2. Sesión vencida o sin red durante el marcaje: debe avisar que **no** se registró; nunca mostrar éxito. (Task 7)
3. Trabajador de una empresa desactivada: rechaza con "La empresa está desactivada." (Task 4)
4. Desactivar un turno que tiene trabajadores: rechaza e indica cuántos hay que reasignar. (Task 5)
5. Excel sin jornadas, o con un nombre que empieza con `=`: se genera, y el nombre queda como texto, no como fórmula. (Task 8)

## Mapa de archivos

| Archivo | Responsabilidad |
|---|---|
| `app/Asistencia/{TipoMarca,OrigenMarca,EstadoJornada}.php` | Enums |
| `app/Asistencia/{Ventana,HorarioJornada,VentanaTurno,CalculadoraExtras}.php` | Motor puro |
| `app/Asistencia/{TurnoVigente,RegistrarMarca,ResultadoMarca,MarcaRechazada,CorregirJornada}.php` | Registro y corrección |
| `app/Asistencia/{ReporteAsistencia,ConvertirAsistencia}.php` | Excel y conversión |
| `app/Casts/FechaHoraChile.php` | UTC en base, hora chilena en código |
| `app/Models/{Turno,Jornada,Marca,Correccion,CambioTurno}.php` | Modelos |
| `app/Http/Controllers/{TurnoController,JornadaController}.php` | Endpoints nuevos |
| `resources/views/layouts/app.blade.php`, `public/css/app.css` | Base visual común, móvil y PC |
| `tests/Concerns/CreaAsistencia.php` | Datos de prueba |

---

### Task 1: Base segura y tests en verde

**Files:**
- Modify: `.env.example`, `.gitignore`, `app/Http/Controllers/Auth/LoginController.php`, `tests/Feature/ExampleTest.php`
- Remove from git: `bootstrap/cache/{events,packages,routes-v7,services}.php`
- Test: `tests/Feature/BaseTest.php`

**Interfaces:** Produces: `php artisan test` en verde y rutas leídas desde `routes/web.php`.

- [ ] **Step 1:** Crear la rama `etapa-1-jornadas` desde `main`, conservando los tres archivos modificados.
- [ ] **Step 2:** En `.env.example`, vaciar `APP_KEY`, `DB_PASSWORD` y `MAIL_PASSWORD`, y dejar `APP_DEBUG=false`. Conservar el resto. Debe hacerse **antes de cualquier commit**. No tocar `.env`.
- [ ] **Step 3:** Escribir los tests:

```php
public function test_env_example_no_contiene_secretos(): void
{
    $env = file_get_contents(base_path('.env.example'));
    foreach (['APP_KEY', 'DB_PASSWORD', 'MAIL_PASSWORD'] as $clave) {
        $this->assertMatchesRegularExpression("/^{$clave}=\s*(#.*)?$/m", $env);
    }
}
public function test_vista_de_login_respeta_mayusculas(): void
{
    // Windows ignora mayúsculas; el servidor Linux no.
    $this->assertContains('Auth', scandir(resource_path('views')));
    $this->assertStringContainsString("view('Auth.login')",
        file_get_contents(app_path('Http/Controllers/Auth/LoginController.php')));
    $this->get('/login')->assertOk();
}
public function test_rutas_no_estan_cacheadas(): void
{
    $this->assertFalse($this->app->routesAreCached());
}
```

- [ ] **Step 4:** Ejecutar `php artisan test --filter=BaseTest`. Esperado: fallan login y rutas.
- [ ] **Step 5:** Cambiar a `view('Auth.login')`. Ejecutar `php artisan optimize:clear`. Quitar los cuatro archivos con `git rm --cached` y agregar `/bootstrap/cache/*.php` a `.gitignore`. En `ExampleTest`, esperar `assertRedirect('/login')`.
- [ ] **Step 6:** Ejecutar `php artisan test`. Esperado: todo PASS.
- [ ] **Step 7:** Commit de los cambios previos del usuario en `HistorialController.php` y `SendScheduledReport.php` (`chore: conserva cambios previos de reportes`). Después, commit de esta tarea (`fix: secretos, login en Linux y rutas cacheadas`).

### Task 2: Motor de horarios

**Files:** Create: `app/Asistencia/{TipoMarca,Ventana,HorarioJornada,VentanaTurno,CalculadoraExtras}.php`. Test: `tests/Unit/{VentanaTurnoTest,CalculadoraExtrasTest}.php`

**Interfaces — Produces:**

```php
enum TipoMarca: string { case Ingreso='ingreso'; case Salida='salida'; case Extra='horas_extras'; }

final readonly class Ventana {
    public CarbonImmutable $desde, $hasta;
    public function contiene(CarbonImmutable $momento): bool;
}
final readonly class HorarioJornada {
    // inicio, fin, ?extrasHasta: CarbonImmutable en America/Santiago; toleranciaMin, margenExtraMin: int
    public function ventana(TipoMarca $tipo): ?Ventana;   // null si es Extra y el turno no tiene
    public function ventanaTotal(): Ventana;              // desde Ingreso hasta el último límite
}
final class VentanaTurno {
    public static function paraFecha(string $entrada, string $salida, ?string $extrasHasta,
        int $toleranciaMin, int $margenExtraMin, string $fecha): HorarioJornada;
    /** @return list<string> errores; vacío si es válido */
    public static function validar(string $entrada, string $salida, ?string $extrasHasta, int $toleranciaMin): array;
}
final class CalculadoraExtras { public static function horas(HorarioJornada $h, CarbonImmutable $marca): int; }
```

- [ ] **Step 1:** Escribir `VentanaTurnoTest` con el turno Prize noche (`17:00`, `01:00`, `03:00`, 30, 10, `2026-12-21`):

```php
$this->assertSame('2026-12-21 16:30', $h->ventana(TipoMarca::Ingreso)->desde->format('Y-m-d H:i'));
$this->assertSame('2026-12-22 01:30', $h->ventana(TipoMarca::Salida)->hasta->format('Y-m-d H:i'));
$this->assertSame('2026-12-22 00:30', $h->ventana(TipoMarca::Extra)->desde->format('Y-m-d H:i'));
$this->assertSame('2026-12-22 03:30', $h->ventana(TipoMarca::Extra)->hasta->format('Y-m-d H:i'));
```

  Más estos casos: día `07:00`-`16:00` sin extras da `ventana(Extra) === null`; `15:00`-`23:30` con extras `01:30` termina el día siguiente a las 01:30; fecha `2026-12-31` termina el `2027-01-01`; marca `01:30:45` está dentro y `01:31:00` fuera. `validar` da error si entrada y salida son iguales y si la ventana total llega a 24 horas (`07:00`, `06:00`, null, 30).
- [ ] **Step 2:** Escribir `CalculadoraExtrasTest` con un data provider para el mismo turno: `00:45`→0, `01:30`→0, `01:49`→0, `01:50`→1, `01:55`→1, `02:30`→1, `02:50`→2, `02:55`→2, `03:20`→2. Repetir `02:55`→2 en las noches de cambio de hora, jornadas `2027-04-03` y `2027-09-04`.
- [ ] **Step 3:** Ejecutar `php artisan test tests/Unit`. Esperado: FAIL por clases inexistentes.
- [ ] **Step 4:** Implementar. Una hora "siguiente" es la primera ocurrencia estrictamente posterior a la base: se fija en el mismo día y, si no es posterior, en el día siguiente. Nunca sumar 24 horas, por el cambio de hora.
- [ ] **Step 5:** Ejecutar `php artisan test tests/Unit`. Esperado: PASS. Commit `feat: motor de horarios de turno`.

### Task 3: Tablas y modelos

**Requiere `database/estructura.sql`**, exportado por el usuario. Sin ese archivo, detenerse aquí y pedirlo.

**Files:**
- Create: `database/migrations/2025_01_01_000000_create_tablas_base.php`, `database/migrations/2026_12_22_000000_create_jornadas.php`, los cinco modelos, `app/Casts/FechaHoraChile.php`, `app/Asistencia/{OrigenMarca,EstadoJornada}.php`, `tests/Concerns/CreaAsistencia.php`
- Modify: `app/Models/{Trabajador,Empresa}.php`
- Test: `tests/Feature/ModeloJornadaTest.php`

**Interfaces — Produces:**

```php
enum OrigenMarca: string { case Qr='qr'; case Rut='rut'; case Manual='manual'; case Automatica='automatica'; case Importada='importada'; }
enum EstadoJornada: string { case EnCurso='en_curso'; case Completa='completa'; case Incompleta='incompleta'; case PorRevisar='por_revisar'; }

Turno::horarioPara(string $fecha): HorarioJornada
Turno::cruzaMedianoche(): bool
Jornada::horario(): HorarioJornada            // desde la copia guardada
Jornada::aplicarHorario(Turno $t, string $fecha): void
Jornada::estado(CarbonImmutable $ahora): EstadoJornada
Jornada::estaVacia(): bool                    // sin ingreso, salida ni extra
Trabajador::turnoHabitual(), jornadas(), cambiosTurno()
Empresa::turnos()                             // ahora apunta a Turno

// CreaAsistencia
crearEmpresa(string $nombre='Prize'): Empresa;  crearTurnoNoche(Empresa $e): Turno;  crearTurnoDia(Empresa $e): Turno
crearTrabajador(Turno $t, string $rut='12345678-5'): Trabajador;  crearUsuario(string $rol='admin'): Usuario
hora(string $local): CarbonImmutable          // hora('2026-12-22 00:50') en America/Santiago
```

- [ ] **Step 1:** Escribir los tests: la hora chilena `2026-12-22 01:00` se guarda como `2026-12-22 04:00:00` y se lee como `01:00`; editar un turno no cambia `Jornada::horario()`; una segunda jornada con igual trabajador, fecha y turno lanza `UniqueConstraintViolationException`; `estado()` devuelve los cuatro valores (prioridad: por revisar, completa, en curso, incompleta).
- [ ] **Step 2:** Ejecutar `php artisan test --filter=ModeloJornadaTest`. Esperado: FAIL.
- [ ] **Step 3:** Migración base: crea `usuarios`, `empresas`, `trabajadores`, `registro_asistencias` y `configuracion_turnos` según `estructura.sql`, cada una solo si `Schema::hasTable` es falso. Su `down()` no hace nada, para no borrar datos reales.
- [ ] **Step 4:** Migración de jornadas: crea `turnos`, `cambios_turno`, `jornadas`, `marcas` y `correcciones` con las columnas del diseño, y `trabajadores.turno_id` nullable. Las claves foráneas usan el tipo exacto de `id` que muestra `estructura.sql`. Índices: `jornadas(trabajador_id, fecha, turno_id)` único, `jornadas(empresa_id, fecha)`, `cambios_turno(trabajador_id, fecha)` único, `turnos(empresa_id, nombre)` único.
- [ ] **Step 5:** Implementar modelos, cast y trait. Ejecutar el test. Esperado: PASS. Commit `feat: tablas y modelos de jornadas`.

### Task 4: Registrar y corregir marcas

**Files:** Create: `app/Asistencia/{TurnoVigente,RegistrarMarca,ResultadoMarca,MarcaRechazada,CorregirJornada}.php`. Test: `tests/Feature/{RegistrarMarcaTest,CorregirJornadaTest}.php`

**Interfaces — Consumes:** Tasks 2 y 3. **Produces:**

```php
TurnoVigente::para(Trabajador $t, string $fecha): ?Turno      // cambio puntual o turno habitual
TurnoVigente::fecha(Turno $t, CarbonImmutable $ahora): string // ayer si su ventana total contiene $ahora; si no, hoy
TurnoVigente::trabajadores(Turno $t, string $fecha): Collection

RegistrarMarca::registrar(string $rut, TipoMarca $tipo, CarbonImmutable $momento, OrigenMarca $origen,
    ?string $usuario = null, ?string $fechaForzada = null, ?string $motivo = null): ResultadoMarca
// ResultadoMarca: Jornada $jornada, TipoMarca $tipo, bool $salidaAutomatica, string $mensaje
// MarcaRechazada extends DomainException: getMessage() es apto para mostrar; bool $fueraDeVentana

CorregirJornada::corregir(Jornada $j, ?CarbonImmutable $ingreso, ?CarbonImmutable $salida,
    ?CarbonImmutable $extra, string $motivo, string $usuario): Jornada
```

- [ ] **Step 1:** Escribir `RegistrarMarcaTest` con un test por cada caso de aceptación, 1 a 19 y 16b, con los valores del diseño. Ejemplo:

```php
public function test_14_extra_sin_salida_crea_salida_automatica(): void
{
    $this->marcar(TipoMarca::Ingreso, '2026-12-21 17:05');
    $r = $this->marcar(TipoMarca::Extra, '2026-12-22 02:55');
    $this->assertSame(2, $r->jornada->horas_extra);
    $this->assertTrue($r->jornada->salida_automatica);
    $this->assertSame('2026-12-22 01:00', $r->jornada->salida_at->format('Y-m-d H:i'));
    $this->assertSame('2026-12-21', $r->jornada->fecha->toDateString());
    $this->assertSame('Extra registrada: 2 horas. Salida completada a las 01:00.', $r->mensaje);
    $this->assertSame(['ingreso', 'salida', 'horas_extras'],
        $r->jornada->marcas()->orderBy('id')->pluck('tipo')->map->value->all());
}
```

- [ ] **Step 2:** Agregar tests de los demás requisitos:
  - RUT `12.345.678-k` encuentra a `12345678-K`; RUT inexistente da "Trabajador no encontrado."; empresa inactiva da "La empresa está desactivada."; sin turno da "Trabajador sin turno asignado."
  - Un cambio puntual de turno manda solo en su fecha.
  - Editar el turno con una jornada en curso no altera la ventana de esa jornada.
  - Con jornada de noche abierta y turno día vigente hoy, Salida a las 01:10 va a la noche de ayer.
  - Fuera de ventana con `fechaForzada` y `motivo` se acepta y guarda el motivo en `nota`; sin motivo se rechaza. El orden se exige igual.
  - Si falla el guardado de la marca, no queda jornada a medias.
- [ ] **Step 3:** Escribir `CorregirJornadaTest`: cambiar la extra recalcula las horas; cada campo cambiado crea una fila en `correcciones`; las `marcas` no cambian; Salida anterior a Ingreso, Salida sin Ingreso y motivo vacío se rechazan; los tres valores en null anulan la jornada, y luego se puede marcar Ingreso otra vez; corregir quita `por_revisar`, salvo que la extra dé 0 horas.
- [ ] **Step 4:** Ejecutar `php artisan test --filter="RegistrarMarcaTest|CorregirJornadaTest"`. Esperado: FAIL.
- [ ] **Step 5:** Implementar. `registrar` abre transacción, bloquea la fila del trabajador con `lockForUpdate` y aplica "A qué jornada pertenece una marca" del diseño. Para cada fecha, una jornada existente con Ingreso tiene prioridad sobre el turno vigente. Una jornada vacía toma el horario vigente antes de usarse.
- [ ] **Step 6:** Ejecutar otra vez. Esperado: PASS. Commit `feat: registro y corrección de jornadas`.

### Task 5: Configuración de turnos

**Files:**
- Create: `app/Http/Controllers/TurnoController.php`, `resources/views/layouts/app.blade.php`, `public/css/app.css`, `public/js/turnos.js`
- Rewrite: `resources/views/configuracion_turnos.blade.php`
- Modify: `app/Http/Controllers/ConfiguracionTurnosController.php` (conserva solo crear, desactivar y reactivar empresa), `routes/web.php`
- Delete: `public/js/configuracion_turnos.js`, `public/css/styles5.css`
- Test: `tests/Feature/TurnoControllerTest.php`

**Interfaces — Produces:** rutas de administrador `turnos.store` (POST `/turnos`), `turnos.update` (PUT `/turnos/{turno}`), `turnos.estado` (POST `/turnos/{turno}/estado`), `turnos.copiar` (POST `/empresas/{empresa}/copiar-turnos`, campo `origen_id`). Layout con secciones `titulo`, `contenido` y stack `scripts`.

- [ ] **Step 1:** Escribir los tests: administrador crea Prize noche con cuatro datos y quedan 30 y 10 por defecto; coordinador es redirigido y no crea nada; nombre repetido en la empresa da 422; turno de 24 horas o con horas iguales da 422; copiar omite los nombres existentes e informa cuántos copió; desactivar un turno con 2 trabajadores da 422 con "Reasigna 2 trabajadores antes de desactivar este turno."; crear empresa genera Día 07:00-16:00 sin extras y Noche 17:00-01:00 con extras hasta 03:00.
- [ ] **Step 2:** Ejecutar `php artisan test --filter=TurnoControllerTest`. Esperado: FAIL.
- [ ] **Step 3:** Implementar controlador, rutas y pantalla: selector de empresa, tarjetas de turno, formulario con "Avanzado" plegado y vista previa en vivo con el texto "Entra lunes 17:00, sale martes 01:00, extras hasta martes 03:00".
- [ ] **Step 4:** `app.css`: diseñado primero para móvil, botones de 44 px mínimo, una columna bajo 768 px, foco visible y colores verdes de `styles.css`. Navegación inferior en móvil y lateral en PC.
- [ ] **Step 5:** Ejecutar los tests. Esperado: PASS. Revisar en navegador a 375 px y 1280 px: sin desplazamiento horizontal y vista previa correcta. Commit `feat: configuración de turnos`.

### Task 6: Turno en trabajadores

**Files:**
- Modify: `app/Http/Controllers/TrabajadorController.php`, `resources/views/trabajadores.blade.php`, `public/js/{crearperfil,editarver}.js`, `routes/web.php`
- Test: `tests/Feature/TrabajadorTurnoTest.php`

**Interfaces — Produces:** `turno_id` reemplaza a `turno` en crear y editar. Rutas de administrador `trabajadores.cambios.store` (POST `/trabajadores/{trabajador}/cambios-turno`, campos `fecha` y `turno_id`) y `trabajadores.cambios.destroy` (DELETE `/trabajadores/{trabajador}/cambios-turno/{cambio}`).

- [ ] **Step 1:** Escribir los tests: crear con un turno de otra empresa da 422; crear y editar guardan `turno_id`, y mantienen `turno` en `Noche` si cruza medianoche o `Día` si no; un segundo cambio para la misma fecha reemplaza al primero; un cambio en una fecha que ya tiene Ingreso da 422 con "Esa fecha ya tiene asistencia registrada."; eliminar al trabajador borra jornadas, marcas, correcciones y cambios.
- [ ] **Step 2:** Ejecutar `php artisan test --filter=TrabajadorTurnoTest`. Esperado: FAIL.
- [ ] **Step 3:** Implementar. El selector de turno muestra solo los turnos activos de la empresa elegida. El perfil agrega "Cambio de turno por un día".
- [ ] **Step 4:** Ejecutar. Esperado: PASS. Commit `feat: turno habitual y cambio por fecha`.

### Task 7: Marcaje, registro manual y faltantes

**Files:**
- Rewrite: `app/Http/Controllers/AsistenciaController.php`, `resources/views/registro_asistencia.blade.php`, `public/js/{asistencia,modal_faltantes,registro_extraordinario}.js`
- Delete: `public/css/styles3.css`
- Test: `tests/Feature/AsistenciaControllerTest.php`

**Interfaces — Consumes:** `RegistrarMarca`, `TurnoVigente`. **Produces:** respuesta `{success, message, data: {tipo, nombres, apellidos, rut, hora, horas_extra, salida_automatica}}`. Código 201 si se registra y 422 si se rechaza, con `fuera_de_ventana`. Faltantes recibe `turno_id` y `tipo`.

- [ ] **Step 1:** Escribir los tests con `Carbon::setTestNow`: registrar por QR y por RUT guarda el origen correcto; el rechazo da 422 con el mensaje exacto y no crea marcas; un error interno da 500 con "No se pudo registrar. Intenta otra vez." y sin detalle técnico; coordinador no puede usar registro manual; registro manual fuera de ventana responde `fuera_de_ventana: true` y se acepta al reenviar `fecha_jornada` y `motivo`; faltantes de noche a las 02:00 del martes consulta el lunes; faltantes respeta cambios puntuales, y para Salida lista solo a quienes tienen Ingreso.
- [ ] **Step 2:** Ejecutar `php artisan test --filter=AsistenciaControllerTest`. Esperado: FAIL.
- [ ] **Step 3:** Implementar el controlador y la pantalla sobre el layout. El último botón elegido queda fijo. El resultado se muestra 2,5 s con color, texto y sonido distinto para éxito y error, y la cámara sigue. El mismo QR no se reenvía hasta 4 s después o hasta leer otro.
- [ ] **Step 4:** En `asistencia.js`, ante 419, 401 o falla de red: mostrar "NO REGISTRADO" con el motivo, mantenerlo hasta que alguien lo cierre y, si venció la sesión, ofrecer el botón "Iniciar sesión".
- [ ] **Step 5:** Ejecutar los tests. Esperado: PASS. Revisar en navegador a 375 px y 1280 px: marcar por RUT, repetir la marca, cortar la red y vencer la sesión. El QR con cámara se prueba en un teléfono real. Commit `feat: pantalla de marcaje`.

### Task 8: Historial, tabla, Excel y correo

**Files:**
- Create: `app/Asistencia/ReporteAsistencia.php`, `app/Http/Controllers/JornadaController.php`
- Modify: `app/Http/Controllers/{HistorialController,TablaAsistenciasController}.php`, `app/Console/Commands/SendScheduledReport.php`, `resources/views/{historial_asistencia,tabla_asistencias}.blade.php`, `public/js/{funciones_historial,tabla_asistencias}.js`, `routes/web.php`
- Test: `tests/Feature/{ReporteAsistenciaTest,HistorialTest}.php`

**Interfaces — Produces:**

```php
ReporteAsistencia::consulta(array $filtros): Builder   // empresa_id, turno_id, rut, desde, hasta, estado; omite jornadas vacías
ReporteAsistencia::excel(?int $empresaId = null): Spreadsheet
```

  Rutas de administrador `jornadas.update` (PUT `/jornadas/{jornada}`) y `jornadas.anular` (POST `/jornadas/{jornada}/anular`). Ambas exigen contraseña y motivo, y reemplazan editar y eliminar registros.

- [ ] **Step 1:** Escribir `ReporteAsistenciaTest`: hojas `Cuenta de asistencias`, `Registro Bruto` y `Hoja Optimizada`; con 1.005 jornadas de igual fecha hay 1.005 filas y ninguna repetida; `Horas Extras` suma horas, no marcas; un trabajador sin jornadas aparece en el resumen con 0; sin jornadas, el bruto dice "No hay registros de asistencia para mostrar."; el nombre `=1+1` queda como texto.
- [ ] **Step 2:** Escribir `HistorialTest`: detalles devuelve una fila por jornada con turno, estado y horas; calcular suma las horas extra del rango; la tabla filtra por estado; corregir con contraseña incorrecta da 401 y no cambia nada; anular conserva las marcas; "Eliminar todo" exige `ELIMINAR` y vacía jornadas, marcas, correcciones y `registro_asistencias`; el comando `app:send-scheduled-report` envía un adjunto (`Mail::fake`) y borra el temporal.
- [ ] **Step 3:** Ejecutar `php artisan test --filter="ReporteAsistenciaTest|HistorialTest"`. Esperado: FAIL.
- [ ] **Step 4:** Implementar. Orden de la consulta: `fecha` descendente e `id` descendente, leída con `lazy(1000)`. El resumen mensual se agrupa en PHP, para no depender de funciones de MySQL. Los textos se escriben con `setCellValueExplicit`. El correo destino pasa a `config('mail.reporte_destino')`, variable `REPORTE_DESTINO`, con el valor actual por defecto.
- [ ] **Step 5:** Ejecutar. Esperado: PASS. Commit `feat: reportes por jornada`.

### Task 9: Conversión de datos antiguos

**Files:** Create: `app/Asistencia/ConvertirAsistencia.php`, `app/Console/Commands/ConvertirAsistenciaCommand.php`. Test: `tests/Feature/ConvertirAsistenciaTest.php`

**Interfaces — Produces:** `php artisan asistencia:convertir {--simular} {--respaldo-hecho}`. Sin `--simular` ni `--respaldo-hecho`, termina con error y pide respaldar.

- [ ] **Step 1:** Escribir los tests: noche del `2026-12-21` con Ingreso 17:05, Salida 00:58 y Extra 02:55 se convierte en una jornada del lunes con 2 horas; fin de extras `00:00:00` queda sin extras y se informa; una jornada antigua con extra en un turno sin extras queda por revisar, con la hora conservada y 0 horas; un trabajador hoy en Día con marcas de madrugada queda en Noche para esa fecha; Ingreso duplicado usa el primero, Salida y Extra duplicadas usan la última, y todas quedan por revisar; una marca sin trabajador, o de una empresa sin turnos, no se convierte y se cuenta; `--simular` no escribe nada; ejecutar dos veces deja las mismas filas; las tablas antiguas conservan todas sus filas.
- [ ] **Step 2:** Ejecutar `php artisan test --filter=ConvertirAsistenciaTest`. Esperado: FAIL.
- [ ] **Step 3:** Implementar según "Conversión de datos actuales" del diseño. Lee con `DB::table`, por trabajador, en transacciones separadas. Si ya hay jornada para ese trabajador y fecha, la omite. Asigna `trabajadores.turno_id` solo si está vacío. Informa totales de marcas leídas, convertidas, por revisar y omitidas; leídas debe ser igual a convertidas más omitidas.
- [ ] **Step 4:** Ejecutar. Esperado: PASS. Commit `feat: conversión de asistencia antigua`.

### Task 10: Limpieza y verificación final

**Files:** Delete: `app/Models/{ConfiguracionTurno,RegistroAsistencia}.php` y rutas sin uso. Create: `docs/despliegue-etapa-1.md`

- [ ] **Step 1:** Buscar `RegistroAsistencia`, `ConfiguracionTurno`, `obtenerFechaContable` y `normalizarTurno` en `app`, `resources`, `routes` y `public/js`. Solo pueden quedar los nombres de tablas antiguas en la conversión y en "Eliminar todo".
- [ ] **Step 2:** Ejecutar `php artisan test` y `vendor/bin/pint --test` sobre los archivos tocados. Esperado: todo PASS.
- [ ] **Step 3:** En una base MySQL de prueba, creada desde `estructura.sql` y nunca la real, ejecutar las migraciones y enviar dos Ingresos simultáneos del mismo RUT. Esperado: un 201, un 422 y una sola marca. SQLite no puede comprobar este bloqueo.
- [ ] **Step 4:** Recorrer en navegador, a 375 px y 1280 px: crear empresa y turno, crear trabajador, marcar, corregir y descargar Excel.
- [ ] **Step 5:** Escribir la guía de despliegue: respaldar la base; `php artisan migrate:status`, porque las tablas pudieron crearse sin migraciones; `migrate`; `asistencia:convertir --simular`; revisar los casos dudosos; `asistencia:convertir --respaldo-hecho`; `optimize:clear`; y cómo volver atrás. Commit `docs: despliegue etapa 1`.
