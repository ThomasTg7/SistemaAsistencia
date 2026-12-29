<?php

namespace Tests\Feature;

use App\Asistencia\CorregirJornada;
use App\Asistencia\FaltantesTurno;
use App\Asistencia\OrigenMarca;
use App\Asistencia\RegistrarMarca;
use App\Asistencia\TipoMarca;
use App\Models\CambioTurno;
use App\Models\Rol;
use App\Models\Trabajador;
use App\Models\Turno;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;

class TrabajadorTurnoTest extends TestCase
{
    use CreaAsistencia, RefreshDatabase;

    private Turno $noche;

    private Turno $dia;

    private string $publico;

    protected function setUp(): void
    {
        parent::setUp();
        // Los QR de prueba no deben quedar en public/ del proyecto.
        $this->publico = sys_get_temp_dir().'/asistencia-'.uniqid();
        $this->app->usePublicPath($this->publico);

        $empresa = $this->crearEmpresa();
        $this->noche = $this->crearTurnoNoche($empresa);
        $this->dia = $this->crearTurnoDia($empresa);
        $this->actingAs($this->crearUsuario());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->publico);
        parent::tearDown();
    }

    private function datos(array $cambios = []): array
    {
        return array_merge([
            'empresa_id' => $this->noche->empresa_id, 'turno_id' => $this->noche->id,
            'nombres' => 'Luis', 'apellidos' => 'Rojas', 'rut' => '12.345.678-5', 'fecha_ingreso' => '2026-12-01',
        ], $cambios);
    }

    public function test_crea_con_turno_y_rut_normalizado(): void
    {
        $this->postJson('/trabajadores', $this->datos())->assertCreated();

        $luis = Trabajador::sole();
        $this->assertSame([$this->noche->id, '12.345.678-5'], [$luis->turno_id, $luis->rut]);
        $this->assertFileDoesNotExist($this->publico.'/qrcodes/12.345.678-5.png');
        $this->postJson('/trabajadores', $this->datos(['rut' => '12345678-5']))->assertUnprocessable()
            ->assertJsonPath('errors.rut.0', 'El valor de RUT ya está registrado.');
    }

    public function test_rechaza_rut_con_formato_invalido(): void
    {
        $this->postJson('/trabajadores', $this->datos(['rut' => '123456780']))->assertUnprocessable()
            ->assertJsonValidationErrors('rut');
        $this->postJson('/trabajadores', $this->datos(['rut' => '../x']))->assertUnprocessable()
            ->assertJsonPath('errors.rut.0', 'Escribe el RUT como 12.345.678-5.');
    }

    public function test_el_rut_sin_separadores_no_se_duplica_con_otro_formato(): void
    {
        $this->postJson('/trabajadores', $this->datos(['rut' => '123456785']))->assertCreated();
        $this->postJson('/trabajadores', $this->datos())->assertUnprocessable()->assertJsonValidationErrors('rut');
        $this->assertSame('12.345.678-5', Trabajador::sole()->rut);
    }

    public function test_rechaza_turno_de_otra_empresa_o_desactivado(): void
    {
        $ajeno = $this->crearTurnoDia($this->crearEmpresa('Otra'));
        $this->postJson('/trabajadores', $this->datos(['turno_id' => $ajeno->id]))->assertUnprocessable()->assertJsonValidationErrors('turno_id');

        $this->noche->update(['activo' => false]);
        $this->postJson('/trabajadores', $this->datos())->assertUnprocessable()->assertJsonValidationErrors('turno_id');
        $this->assertSame(0, Trabajador::count());
    }

    public function test_editar_cambia_el_turno_habitual(): void
    {
        $ana = $this->crearTrabajador($this->noche);
        $this->putJson('/trabajadores/update', $this->datos(['id' => $ana->id, 'turno_id' => $this->dia->id]))->assertOk();

        $this->assertSame($this->dia->id, $ana->fresh()->turno_id);
    }

    public function test_cambio_de_turno_por_un_dia(): void
    {
        $ana = $this->crearTrabajador($this->noche);
        $url = "/trabajadores/{$ana->id}/cambios-turno";

        $tarde = $this->noche->empresa->turnos()->create(['nombre' => 'Tarde', 'hora_entrada' => '14:00', 'hora_salida' => '22:00']);
        $this->postJson($url, ['fecha' => '2026-12-22', 'turno_id' => $tarde->id])->assertCreated();
        $this->postJson($url, ['fecha' => '2026-12-22', 'turno_id' => $this->dia->id])->assertCreated();
        $cambio = CambioTurno::sole();
        $this->assertSame($this->dia->id, $cambio->turno_id);

        $this->getJson("/trabajadores/{$ana->id}")->assertOk()
            ->assertJsonPath('turno_id', $this->noche->id)
            ->assertJsonPath('cambios_turno.0.fecha', '2026-12-22')
            ->assertJsonPath('cambios_turno.0.turno', 'Día');

        $this->deleteJson("$url/{$cambio->id}")->assertOk();
        $this->assertSame(0, CambioTurno::count());
    }

    public function test_no_borra_el_cambio_de_otra_persona(): void
    {
        $ana = $this->crearTrabajador($this->noche);
        $luis = $this->crearTrabajador($this->noche, '11111111-1');
        $cambio = CambioTurno::create(['trabajador_id' => $ana->id, 'turno_id' => $this->dia->id, 'fecha' => '2026-12-22']);

        $this->deleteJson("/trabajadores/{$luis->id}/cambios-turno/{$cambio->id}")->assertNotFound();
        $this->assertSame(1, CambioTurno::count());
    }

    public function test_no_cambia_el_turno_de_un_dia_con_asistencia(): void
    {
        $ana = $this->crearTrabajador($this->noche);
        app(RegistrarMarca::class)->registrar($ana->rut, TipoMarca::Ingreso, $this->hora('2026-12-21 17:00'), OrigenMarca::Qr);

        $this->postJson("/trabajadores/{$ana->id}/cambios-turno", ['fecha' => '2026-12-21', 'turno_id' => $this->dia->id])
            ->assertUnprocessable()->assertJsonPath('message', 'Esa fecha ya tiene asistencia registrada.');
    }

    public function test_coordinador_no_cambia_turnos(): void
    {
        $ana = $this->crearTrabajador($this->noche);
        $this->actingAs($this->crearUsuario('coordinador'));

        $this->postJson("/trabajadores/{$ana->id}/cambios-turno", ['fecha' => '2026-12-22', 'turno_id' => $this->dia->id])->assertForbidden();
        $this->get('/trabajadores')->assertOk();
    }

    public function test_la_ruta_de_borrado_ya_no_existe_y_conserva_la_asistencia(): void
    {
        $ana = $this->crearTrabajador($this->noche);
        $jornada = app(RegistrarMarca::class)->registrar($ana->rut, TipoMarca::Ingreso, $this->hora('2026-12-21 17:00'), OrigenMarca::Qr)->jornada;
        app(CorregirJornada::class)->corregir($jornada, $this->hora('2026-12-21 17:10'), null, null, 'Prueba', 'admin');
        CambioTurno::create(['trabajador_id' => $ana->id, 'turno_id' => $this->dia->id, 'fecha' => '2026-12-22']);

        $this->deleteJson('/trabajadores/destroy', ['id' => $ana->id, 'clave' => 'ELIMINAR'])->assertNotFound();

        foreach (['trabajadores', 'jornadas', 'marcas', 'correcciones', 'cambios_turno'] as $tabla) {
            $this->assertSame(1, DB::table($tabla)->count(), $tabla);
        }
    }

    public function test_la_pantalla_muestra_el_turno_y_solo_los_activos_para_elegir(): void
    {
        $this->crearTrabajador($this->noche);
        $this->dia->update(['activo' => false]);

        $this->get('/trabajadores')->assertOk()->assertSeeInOrder(['data-rut=', 'Noche'], false)->assertDontSee('>Día</option>', false);
    }

    public function test_la_ficha_muestra_datos_y_ultimos_dias(): void
    {
        $ana = $this->crearTrabajador($this->noche);
        app(RegistrarMarca::class)->registrar($ana->rut, TipoMarca::Ingreso, $this->hora('2026-12-21 17:00'), OrigenMarca::Qr);

        $this->get("/trabajadores/{$ana->id}/ficha")->assertOk()->assertSee('Ana María Soto Pérez')->assertSee('12.345.678-5')
            ->assertSee('Editar datos')->assertSee('Lunes 21');
        $this->actingAs($this->crearUsuario('coordinador'));
        $this->get("/trabajadores/{$ana->id}/ficha")->assertOk()->assertDontSee('Editar datos');
        $this->get('/trabajadores/999/ficha')->assertNotFound();
    }

    public function test_el_qr_se_genera_aunque_no_exista_la_imagen(): void
    {
        $ana = $this->crearTrabajador($this->noche);

        $r = $this->get("/trabajadores/{$ana->id}/qr")->assertOk()->assertHeader('content-type', 'image/png');
        $this->assertStringStartsWith("\x89PNG", $r->getContent());
        $this->assertDatabaseMissing('actividad', ['accion' => 'personas.credenciales.descargar']);
        $this->get("/trabajadores/{$ana->id}/qr?descargar=1")->assertOk();
        $this->assertDatabaseHas('actividad', ['accion' => 'personas.credenciales.descargar', 'referencia' => $ana->id]);
    }

    public function test_rechaza_rut_con_digito_verificador_incorrecto(): void
    {
        $this->postJson('/trabajadores', $this->datos(['rut' => '12345678-9']))->assertUnprocessable()
            ->assertJsonPath('errors.rut.0', 'El RUT 12.345.678-9 no es válido. Revisa el dígito verificador.');
    }

    public function test_mover_de_empresa_quita_los_cambios_pendientes_de_la_anterior(): void
    {
        $ana = $this->crearTrabajador($this->noche);
        $hoy = CarbonImmutable::now('America/Santiago');
        $pasado = $ana->cambiosTurno()->create(['fecha' => $hoy->subDays(2)->toDateString(), 'turno_id' => $this->dia->id]);
        $ana->cambiosTurno()->create(['fecha' => $hoy->addDay()->toDateString(), 'turno_id' => $this->dia->id]);
        $otro = $this->crearTurnoDia($this->crearEmpresa('Otra'));

        $traslado = $this->datos(['id' => $ana->id, 'empresa_id' => $otro->empresa_id, 'turno_id' => $otro->id]);
        $this->putJson('/trabajadores/update', $traslado)->assertConflict()->assertJsonPath('cambios_futuros', 1);
        $this->assertSame(2, $ana->cambiosTurno()->count());
        $this->putJson('/trabajadores/update', $traslado + ['confirmar_cambios' => 1])->assertOk();

        $this->assertSame([$pasado->id], $ana->cambiosTurno()->pluck('id')->all());
    }

    public function test_busca_por_rut_en_cualquier_formato(): void
    {
        $this->crearTrabajador($this->noche, '12345678-K');
        $this->crearTrabajador($this->noche, '11111111-1');

        foreach (['12.345.678-k', '12345678k', '12.345'] as $texto) {
            $this->get('/trabajadores?buscar_rut='.$texto)->assertOk()->assertSee('data-rut="12.345.678-K"', false)->assertDontSee('data-rut="11.111.111-1"', false);
        }
    }

    public function test_editar_no_concede_datos_privados_ni_asignaciones_o_historial(): void
    {
        $ana = $this->crearTrabajador($this->noche);
        $ana->update(['numero_cuenta' => 'Cuenta reservada 9991']);
        $rol = Rol::create(['nombre' => 'Datos básicos']);
        $rol->reemplazarPermisos(['personas.ver', 'personas.editar']);
        $usuario = $this->crearUsuario('coordinador');
        $usuario->asignarRol($rol);
        $usuario->save();
        $this->actingAs($usuario);

        $this->get("/trabajadores/{$ana->id}/ficha")->assertOk()->assertSee('Editar datos')
            ->assertDontSee('Cuenta reservada 9991')->assertDontSee('numero_cuenta')
            ->assertDontSee('Últimos días')->assertDontSee('Descargar QR')->assertDontSee('Cambiar turno habitual');
        $this->getJson("/trabajadores/{$ana->id}")->assertOk()->assertJsonMissingPath('numero_cuenta')->assertJsonMissingPath('cambios_turno');
        $this->get("/trabajadores/{$ana->id}/qr")->assertForbidden();
        $datos = ['id' => $ana->id, 'nombres' => 'Ana', 'apellidos' => 'Soto Pérez', 'fecha_ingreso' => '2026-12-01'];
        $this->putJson('/trabajadores/update', $datos + ['numero_cuenta' => 'Cambio indebido'])->assertForbidden();
        $this->putJson('/trabajadores/update', $datos + ['turno_id' => $this->dia->id])->assertForbidden();
        $this->putJson('/trabajadores/update', $datos)->assertOk();
        $this->assertSame(['Ana', 'Cuenta reservada 9991', $this->noche->id], [
            $ana->fresh()->nombres, $ana->fresh()->numero_cuenta, $ana->fresh()->turno_id,
        ]);
    }

    public function test_traslado_conserva_la_jornada_y_aplica_el_turno_de_destino_ese_dia(): void
    {
        $ana = $this->crearTrabajador($this->noche);
        $fecha = '2026-12-22';
        $this->travelTo($this->hora("$fecha 16:45"));
        $excepcion = $ana->cambiosTurno()->create(['fecha' => $fecha, 'turno_id' => $this->dia->id]);
        $marcador = app(RegistrarMarca::class);
        $origen = $marcador->registrar($ana->rut, TipoMarca::Ingreso, $this->hora("$fecha 07:00"), OrigenMarca::Qr)->jornada;
        $destino = $this->crearTurnoNoche($this->crearEmpresa('Destino'));
        $traslado = ['empresa_id' => $destino->empresa_id, 'turno_id' => $destino->id];
        $url = route('trabajadores.trasladar', $ana);
        $this->putJson($url, $traslado)->assertConflict();
        $marcador->registrar($ana->rut, TipoMarca::Salida, $this->hora("$fecha 16:00"), OrigenMarca::Qr);
        $this->putJson($url, $traslado)->assertOk();

        $this->assertSame([$ana->id], FaltantesTurno::consultar($destino, $fecha, TipoMarca::Ingreso)['trabajadores']->modelKeys());
        $nueva = $marcador->registrar($ana->rut, TipoMarca::Ingreso, $this->hora("$fecha 17:00"), OrigenMarca::Qr)->jornada;
        $this->assertSame($destino->id, $nueva->turno_id);
        $this->assertSame($excepcion->id, $ana->cambiosTurno()->sole()->id);
        $corregida = app(CorregirJornada::class)->corregir(
            $origen, $this->hora("$fecha 07:05"), $this->hora("$fecha 16:00"), null, 'Ajuste del registro original', 'admin',
        );
        $this->assertSame([$this->dia->empresa_id, $this->dia->id, '07:00'], [
            $corregida->empresa_id, $corregida->turno_id, $corregida->inicio_programado->format('H:i'),
        ]);
    }

    public function test_corregir_nombre_de_empresa_conserva_su_id_y_rechaza_duplicados(): void
    {
        $empresa = $this->noche->empresa;
        $otra = $this->crearEmpresa('Fundo Otro');
        $url = route('configuracion.turnos.empresa.editar', $empresa);
        $this->putJson($url, ['nombre_empresa' => 'fundo  otro'])->assertUnprocessable();
        $this->putJson($url, ['nombre_empresa' => 'Fundo Norte'])->assertOk();
        $this->assertSame('Fundo Norte', $empresa->fresh()->nombre);
        $this->assertSame($empresa->id, $this->noche->fresh()->empresa_id);
        $this->assertSame('Fundo Otro', $otra->fresh()->nombre);
    }

    public function test_no_programa_el_mismo_turno_habitual(): void
    {
        $ana = $this->crearTrabajador($this->noche);
        $this->postJson("/trabajadores/{$ana->id}/cambios-turno", ['fecha' => '2026-12-22', 'turno_id' => $this->noche->id])
            ->assertUnprocessable()->assertJsonPath('message', 'Ese ya es su turno habitual.');
        $this->assertSame(0, CambioTurno::count());
    }

    public function test_la_fecha_de_ingreso_tiene_limites(): void
    {
        $this->travelTo($this->hora('2026-12-29 10:00'));
        $mensaje = 'La fecha de ingreso debe estar entre 01/01/1950 y 29/12/2027.';
        foreach (['1026-12-29', '1949-12-31', '2027-12-30', '2062-12-29'] as $fecha) {
            $this->postJson('/trabajadores', $this->datos(['fecha_ingreso' => $fecha]))
                ->assertUnprocessable()->assertJsonPath('errors.fecha_ingreso.0', $mensaje);
        }
        $this->postJson('/trabajadores', $this->datos(['fecha_ingreso' => '1950-01-01']))->assertCreated();
        $this->postJson('/trabajadores', $this->datos(['rut' => '11.111.111-1', 'fecha_ingreso' => '2027-12-29']))->assertCreated();

        $luis = Trabajador::where('rut', '12.345.678-5')->sole();
        $this->putJson('/trabajadores/update', ['id' => $luis->id] + $this->datos(['fecha_ingreso' => '2062-12-29']))
            ->assertUnprocessable()->assertJsonPath('errors.fecha_ingreso.0', $mensaje);
        $this->postJson("/trabajadores/{$luis->id}/baja")->assertOk();
        $this->postJson("/trabajadores/{$luis->id}/reactivar", ['fecha_ingreso' => '2062-12-29'])
            ->assertUnprocessable()->assertJsonPath('errors.fecha_ingreso.0', $mensaje);
    }

    public function test_banco_otro_exige_el_nombre_y_no_borra_el_guardado(): void
    {
        $mensaje = 'Escribe el nombre del banco o elige «Sin indicar».';
        $this->postJson('/trabajadores', $this->datos(['banco' => 'Otro', 'banco_otro' => ' ']))
            ->assertUnprocessable()->assertJsonPath('errors.banco_otro.0', $mensaje);
        $this->postJson('/trabajadores', $this->datos(['banco' => 'Otro', 'banco_otro' => 'Coopeuch']))->assertCreated();

        $luis = Trabajador::sole();
        $this->putJson('/trabajadores/update', ['id' => $luis->id] + $this->datos(['banco' => 'Otro', 'banco_otro' => '']))
            ->assertUnprocessable()->assertJsonPath('errors.banco_otro.0', $mensaje);
        $this->assertSame('Coopeuch', $luis->fresh()->banco);
        $this->putJson('/trabajadores/update', ['id' => $luis->id] + $this->datos(['banco' => '', 'banco_otro' => '']))->assertOk();
        $this->assertNull($luis->fresh()->banco);
    }

    public function test_telefono_y_cuenta_no_aceptan_letras(): void
    {
        $this->postJson('/trabajadores', $this->datos(['numero_contacto' => 'no tengo', 'numero_cuenta' => '12a']))
            ->assertUnprocessable()
            ->assertJsonPath('errors.numero_contacto.0', 'El teléfono solo admite números, espacios, +, guiones y paréntesis.')
            ->assertJsonPath('errors.numero_cuenta.0', 'El número de cuenta solo admite números, espacios y guiones.');
        $this->postJson('/trabajadores', $this->datos(['numero_contacto' => '+56 (9) 1234-5678', 'numero_cuenta' => '000-12 345']))
            ->assertCreated();
    }
}
