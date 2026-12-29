<?php

namespace Tests\Feature;

use App\Asistencia\OrigenMarca;
use App\Models\CambioTurno;
use App\Models\Jornada;
use App\Models\Marca;
use App\Models\Trabajador;
use App\Models\Turno;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;

class AsistenciaControllerTest extends TestCase
{
    use CreaAsistencia, RefreshDatabase;

    private Turno $noche;

    private Trabajador $ana;

    protected function setUp(): void
    {
        parent::setUp();
        $this->noche = $this->crearTurnoNoche($this->crearEmpresa());
        $this->ana = $this->crearTrabajador($this->noche);
        $this->actingAs($this->crearUsuario('coordinador'));
    }

    private function alas(string $hora): static
    {
        Carbon::setTestNow($this->hora($hora));
        CarbonImmutable::setTestNow($this->hora($hora));

        return $this;
    }

    private function marcar(string $tipo, string $origen = 'qr', string $rut = '12345678-5'): TestResponse
    {
        return $this->postJson('/registro-asistencia', compact('rut', 'tipo', 'origen'));
    }

    public function test_registra_por_qr_y_por_rut(): void
    {
        $this->alas('2026-12-21 17:05')->marcar('ingreso')->assertCreated()->assertExactJson([
            'success' => true,
            'message' => 'Ingreso registrado a las 17:05.',
            'data' => [
                'tipo' => 'ingreso', 'nombres' => 'Ana María', 'apellidos' => 'Soto Pérez', 'rut' => '12.345.678-5',
                'hora' => '17:05', 'horas_extra' => 0, 'salida_automatica' => false,
            ],
        ]);
        $this->alas('2026-12-22 02:55')->marcar('horas_extras', 'rut', '12.345.678-5')->assertCreated()
            ->assertJsonPath('data.horas_extra', 2)->assertJsonPath('data.salida_automatica', true);

        $marcas = Marca::orderBy('id')->get();
        $this->assertSame([OrigenMarca::Qr, OrigenMarca::Automatica, OrigenMarca::Rut], $marcas->pluck('origen')->all());
        $this->assertSame('coordinador', $marcas[0]->usuario);
    }

    public function test_rechazo_informa_el_motivo_y_no_guarda(): void
    {
        $this->alas('2026-12-21 17:05')->marcar('salida')->assertUnprocessable()
            ->assertExactJson(['success' => false, 'message' => 'Falta marcar ingreso.', 'fuera_de_ventana' => false]);
        $this->assertSame(0, Marca::count());
    }

    public function test_datos_invalidos(): void
    {
        $this->marcar('almuerzo')->assertUnprocessable()->assertJsonValidationErrors('tipo');
        $this->marcar('ingreso', 'automatica')->assertUnprocessable()->assertJsonValidationErrors('origen');
        $this->marcar('ingreso', 'qr', '')->assertUnprocessable()->assertJsonValidationErrors('rut');
    }

    public function test_error_interno_no_muestra_detalles(): void
    {
        Marca::creating(fn () => throw new \RuntimeException('SQL secreto'));
        try {
            $r = $this->alas('2026-12-21 17:05')->marcar('ingreso');
        } finally {
            Marca::flushEventListeners();
        }

        $r->assertInternalServerError()->assertExactJson(['success' => false, 'message' => 'No se pudo registrar. Intenta otra vez.']);
        $this->assertSame(0, Jornada::count());
    }

    public function test_sin_sesion_no_registra(): void
    {
        auth()->logout();
        $this->marcar('ingreso')->assertUnauthorized();
    }

    public function test_registro_manual_solo_para_administrador(): void
    {
        $datos = ['rut' => '12345678-5', 'tipo' => 'ingreso', 'fecha' => '2026-12-22', 'hora' => '02:10'];
        $this->alas('2026-12-22 10:00')->postJson('/asistencia/registrar-extraordinario', $datos)->assertForbidden();

        $this->actingAs($this->crearUsuario());
        $this->postJson('/asistencia/registrar-extraordinario', $datos)->assertUnprocessable()
            ->assertJsonPath('fuera_de_ventana', true)
            ->assertJsonPath('message', 'Fuera de horario. Ingreso permitido de 16:30 a 01:30.');
        $this->postJson('/asistencia/registrar-extraordinario', $datos + ['fecha_jornada' => '2026-12-21', 'motivo' => 'Sin luz'])
            ->assertCreated();

        $this->assertSame('2026-12-21', Jornada::sole()->fecha->toDateString());
        $this->assertSame(OrigenMarca::Manual, Marca::sole()->origen);
    }

    public function test_registro_manual_rechaza_horas_futuras(): void
    {
        $this->actingAs($this->crearUsuario());
        $this->alas('2026-12-21 17:05')->postJson('/asistencia/registrar-extraordinario', [
            'rut' => '12345678-5', 'tipo' => 'ingreso', 'fecha' => '2026-12-21', 'hora' => '17:06',
        ])->assertUnprocessable()->assertJsonPath('message', 'Esa hora todavía no ocurre.');
    }

    public function test_faltantes_de_madrugada_consulta_la_noche_anterior(): void
    {
        $luis = $this->crearTrabajador($this->noche, '11111111-1');
        $this->alas('2026-12-21 17:05')->marcar('ingreso');

        $this->alas('2026-12-22 02:00')->faltantes('ingreso')
            ->assertJsonPath('fecha', '2026-12-21')->assertJsonPath('total', 2)
            ->assertJsonPath('trabajadores.*.rut', [$luis->rut]);
        $this->faltantes('salida')->assertJsonPath('trabajadores.*.rut', [$this->ana->rut]);
        $this->faltantes('horas_extras')->assertJsonPath('trabajadores', []);

        $this->alas('2026-12-22 10:00')->faltantes('ingreso')->assertJsonPath('fecha', '2026-12-22');
    }

    public function test_faltantes_respeta_cambios_puntuales(): void
    {
        $dia = $this->crearTurnoDia($this->noche->empresa);
        CambioTurno::create(['trabajador_id' => $this->ana->id, 'turno_id' => $dia->id, 'fecha' => '2026-12-22']);

        $this->alas('2026-12-22 17:30')->faltantes('ingreso')->assertJsonPath('total', 0);
        $this->faltantes('ingreso', $dia)->assertJsonPath('trabajadores.*.rut', [$this->ana->rut]);
    }

    private function faltantes(string $tipo, ?Turno $turno = null): TestResponse
    {
        return $this->getJson('/asistencia/faltantes?'.http_build_query(['turno_id' => ($turno ?? $this->noche)->id, 'tipo' => $tipo]))->assertOk();
    }

    public function test_pantalla_segun_rol(): void
    {
        $this->get('/registro-asistencia')->assertOk()->assertSee('Prize')->assertDontSee('Registro manual');
        $this->actingAs($this->crearUsuario());
        $this->get('/registro-asistencia')->assertOk()->assertSee('Registro manual');
    }

    public function test_ultima_confirmacion_del_movil_se_mantiene_solo_para_su_cuenta_y_sesion(): void
    {
        $this->alas('2026-12-22 17:00');
        $this->get('/registro-asistencia')->assertOk()->assertViewHas('ultimaPropia', fn ($marca) => $marca === null);
        $id = (string) \Illuminate\Support\Str::uuid();
        $this->postJson('/registro-asistencia', [
            'operacion' => $id, 'tipo' => 'ingreso', 'origen' => 'rut', 'rut' => $this->ana->rut,
        ])->assertCreated();
        $this->get('/registro-asistencia')->assertOk()
            ->assertViewHas('ultimaPropia', fn ($marca) => $marca?->operacion === $id)
            ->assertSee('Ingreso 17:00')->assertDontSee($this->ana->rut);
        $this->actingAs($this->crearUsuario())->get('/registro-asistencia')
            ->assertOk()->assertViewHas('ultimaPropia', fn ($marca) => $marca === null);
    }

    public function test_una_peticion_incierta_se_consulta_y_repetirla_no_duplica(): void
    {
        $this->alas('2026-12-22 17:00');
        $id = (string) \Illuminate\Support\Str::uuid();
        $datos = ['operacion' => $id, 'tipo' => 'ingreso', 'origen' => 'qr', 'rut' => $this->ana->rut];
        $this->getJson("/asistencia/confirmacion/$id")->assertNotFound();
        $this->postJson('/registro-asistencia', $datos)->assertCreated();
        $this->getJson("/asistencia/confirmacion/$id")->assertOk()->assertJsonPath('data.hora', '17:00');
        $this->postJson('/registro-asistencia', $datos)->assertOk();
        $datos['tipo'] = 'salida';
        $this->postJson('/registro-asistencia', $datos)->assertStatus(409);
        $this->assertSame(1, Marca::count());
        $this->actingAs($this->crearUsuario());
        $this->getJson("/asistencia/confirmacion/$id")->assertNotFound();
    }
}
