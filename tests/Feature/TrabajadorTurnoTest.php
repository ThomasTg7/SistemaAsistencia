<?php

namespace Tests\Feature;

use App\Asistencia\CorregirJornada;
use App\Asistencia\OrigenMarca;
use App\Asistencia\RegistrarMarca;
use App\Asistencia\TipoMarca;
use App\Models\CambioTurno;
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
        $this->assertSame([$this->noche->id, '12345678-5'], [$luis->turno_id, $luis->rut]);
        $this->assertFileExists($this->publico.'/qrcodes/12345678-5.png');
        $this->postJson('/trabajadores', $this->datos(['rut' => '12345678-5']))->assertUnprocessable()
            ->assertJsonPath('errors.rut.0', 'El valor de RUT ya está registrado.');
    }

    public function test_rechaza_rut_con_formato_invalido(): void
    {
        $this->postJson('/trabajadores', $this->datos(['rut' => '../x']))->assertUnprocessable()
            ->assertJsonPath('errors.rut.0', 'Escribe el RUT como 12345678-5.');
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

        $this->postJson($url, ['fecha' => '2026-12-22', 'turno_id' => $this->noche->id])->assertCreated();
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

        $this->get("/trabajadores/{$ana->id}/ficha")->assertOk()->assertSee('Ana María Soto Pérez')->assertSee('12345678-5')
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
    }

    public function test_rechaza_rut_con_digito_verificador_incorrecto(): void
    {
        $this->postJson('/trabajadores', $this->datos(['rut' => '12345678-9']))->assertUnprocessable()
            ->assertJsonPath('errors.rut.0', 'El RUT 12345678-9 no es válido. Revisa el dígito verificador.');
    }

    public function test_mover_de_empresa_quita_los_cambios_pendientes_de_la_anterior(): void
    {
        $ana = $this->crearTrabajador($this->noche);
        $hoy = CarbonImmutable::now('America/Santiago');
        $pasado = $ana->cambiosTurno()->create(['fecha' => $hoy->subDays(2)->toDateString(), 'turno_id' => $this->dia->id]);
        $ana->cambiosTurno()->create(['fecha' => $hoy->addDay()->toDateString(), 'turno_id' => $this->dia->id]);
        $otro = $this->crearTurnoDia($this->crearEmpresa('Otra'));

        $this->putJson('/trabajadores/update', $this->datos(['id' => $ana->id, 'empresa_id' => $otro->empresa_id, 'turno_id' => $otro->id]))->assertOk();

        $this->assertSame([$pasado->id], $ana->cambiosTurno()->pluck('id')->all());
    }

    public function test_busca_por_rut_en_cualquier_formato(): void
    {
        $this->crearTrabajador($this->noche, '12345678-K');
        $this->crearTrabajador($this->noche, '11111111-1');

        foreach (['12.345.678-k', '12345678k', '12.345'] as $texto) {
            $this->get('/trabajadores?buscar_rut='.$texto)->assertOk()->assertSee('data-rut="12345678-K"', false)->assertDontSee('data-rut="11111111-1"', false);
        }
    }
}
