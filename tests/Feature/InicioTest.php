<?php

namespace Tests\Feature;

use App\Asistencia\OrigenMarca;
use App\Asistencia\RegistrarMarca;
use App\Asistencia\TableroTurnos;
use App\Asistencia\TipoMarca;
use App\Models\Trabajador;
use App\Models\Turno;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;

class InicioTest extends TestCase
{
    use CreaAsistencia, RefreshDatabase;

    private Turno $dia;

    private Turno $noche;

    private Trabajador $ana;

    private Trabajador $luis;

    private Trabajador $rosa;

    protected function setUp(): void
    {
        parent::setUp();
        $empresa = $this->crearEmpresa();
        [$this->dia, $this->noche] = [$this->crearTurnoDia($empresa), $this->crearTurnoNoche($empresa)];
        $this->ana = $this->crearTrabajador($this->noche);
        $this->luis = $this->crearTrabajador($this->noche, '11111111-1');
        $this->rosa = $this->crearTrabajador($this->dia, '22222222-2');
        $this->marcar($this->rosa, TipoMarca::Ingreso, '2026-12-22 06:55');
        $this->marcar($this->rosa, TipoMarca::Salida, '2026-12-22 16:04');
        $this->marcar($this->ana, TipoMarca::Ingreso, '2026-12-22 17:02');
        $this->actingAs($this->crearUsuario());
    }

    private function marcar(Trabajador $persona, TipoMarca $tipo, string $hora): void
    {
        app(RegistrarMarca::class)->registrar($persona->rut, $tipo, $this->hora($hora), OrigenMarca::Qr);
    }

    private function alas(string $hora): TableroTurnos
    {
        CarbonImmutable::setTestNow($this->hora($hora));

        return new TableroTurnos(CarbonImmutable::now());
    }

    public function test_muestra_quien_esta_adentro_y_quien_falta(): void
    {
        $tablero = $this->alas('2026-12-22 21:00');

        $this->assertCount(1, $tablero->turnos);
        $fila = $tablero->turnos[0];
        $this->assertSame([$this->noche->id, '2026-12-22', true], [$fila->turno->id, $fila->fecha, $fila->empezo]);
        $this->assertSame([$this->ana->id], $fila->adentro->pluck('trabajador_id')->all());
        $this->assertSame([$this->luis->id], $fila->faltan->pluck('id')->all());
        $this->assertSame([
            $this->ana->id => ['adentro', 'Desde 17:02'],
            $this->luis->id => ['falta', 'Sin ingreso'],
            $this->rosa->id => ['salio', 'Salió 16:04'],
        ], collect($tablero->personas())->sortKeys()->all());
    }

    public function test_pasada_medianoche_sigue_siendo_el_turno_de_ayer(): void
    {
        $tablero = $this->alas('2026-12-23 00:30');

        $this->assertSame('2026-12-22', $tablero->turnos[0]->fecha);
        $this->assertSame(1, $tablero->adentro());
    }

    public function test_antes_de_la_entrada_nadie_esta_atrasado(): void
    {
        $tablero = $this->alas('2026-12-23 16:40');

        $this->assertSame(['falta', 'Por llegar'], $tablero->personas()[$this->luis->id]);
        $this->assertSame(0, $tablero->adentro());
        $this->get('/inicio')->assertOk()
            ->assertSee('<dt>Sin ingreso</dt><dd>0', false)
            ->assertSee('por llegar');
    }

    public function test_la_pantalla_lista_lo_pendiente(): void
    {
        $this->alas('2026-12-22 21:00');
        $this->get('/inicio')->assertOk()->assertSee('1 persona trabajando ahora')->assertSee('No hay avisos de asistencia')
            ->assertSee('<dt>Trabajando ahora</dt><dd>1', false)
            ->assertSee('<dt>Sin ingreso</dt><dd>1', false)
            ->assertSee('<dt>Turnos abiertos</dt><dd>1', false);

        $this->alas('2026-12-23 12:00');
        $this->get('/inicio')->assertOk()->assertSee('Nadie trabajando ahora')->assertSee('Sin salida registrada')->assertSee('Ana María');
    }

    public function test_menu_segun_rol(): void
    {
        $this->get('/inicio')->assertSee('Turnos')->assertSee('Mi cuenta');
        $this->get('/cuenta')->assertOk()->assertSee('Cambiar contraseña')->assertSee('Cerrar sesión');

        $this->actingAs($this->crearUsuario('coordinador'));
        $this->get('/inicio')->assertSee('Turnos')->assertDontSee('Usuarios y roles');
        $this->get('/cuenta')->assertOk()->assertSee('Cambiar contraseña')->assertSee('Cerrar sesión');
    }
}
