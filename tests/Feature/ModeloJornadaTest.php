<?php

namespace Tests\Feature;

use App\Asistencia\EstadoJornada;
use App\Models\Jornada;
use App\Models\Turno;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;

class ModeloJornadaTest extends TestCase
{
    use CreaAsistencia, RefreshDatabase;

    private Turno $noche;

    protected function setUp(): void
    {
        parent::setUp();
        $this->noche = $this->crearTurnoNoche($this->crearEmpresa());
    }

    private function jornada(string $fecha = '2026-12-21'): Jornada
    {
        $trabajador = $this->noche->empresa->trabajadores()->first() ?? $this->crearTrabajador($this->noche);
        $jornada = new Jornada(['trabajador_id' => $trabajador->id]);
        $jornada->aplicarHorario($this->noche, $fecha);
        $jornada->save();

        return $jornada->fresh();
    }

    public function test_turno_nuevo_trae_tolerancia_y_margen_por_defecto(): void
    {
        $this->assertSame(30, $this->noche->tolerancia_min);
        $this->assertSame(10, $this->noche->margen_extra_min);
        $this->assertTrue($this->noche->activo);
    }

    public function test_turno_sabe_si_cruza_medianoche(): void
    {
        $this->assertTrue($this->noche->cruzaMedianoche());
        $this->assertFalse($this->crearTurnoDia($this->noche->empresa)->cruzaMedianoche());
    }

    public function test_guarda_en_utc_y_lee_en_hora_chilena(): void
    {
        $jornada = $this->jornada();

        $this->assertSame('2026-12-22 04:00:00', DB::table('jornadas')->value('fin_programado'));
        $this->assertSame('2026-12-22 01:00', $jornada->fin_programado->format('Y-m-d H:i'));
        $this->assertSame('America/Santiago', $jornada->fin_programado->getTimezone()->getName());
        $this->assertSame('2026-12-22 03:30', $jornada->cierra_at->format('Y-m-d H:i'));
    }

    public function test_la_fecha_se_guarda_sin_hora(): void
    {
        $jornada = $this->jornada();

        $this->assertSame('2026-12-21', DB::table('jornadas')->value('fecha'));
        $this->assertSame('2026-12-21', $jornada->fecha->toDateString());
    }

    public function test_editar_el_turno_no_cambia_la_jornada(): void
    {
        $jornada = $this->jornada();
        $this->noche->update(['hora_salida' => '02:00', 'tolerancia_min' => 5, 'extras_hasta' => null]);

        $horario = $jornada->fresh()->horario();
        $this->assertSame('01:00', $horario->fin->format('H:i'));
        $this->assertSame('03:00', $horario->extrasHasta->format('H:i'));
        $this->assertSame(30, $horario->toleranciaMin);
    }

    public function test_no_admite_dos_jornadas_iguales(): void
    {
        $this->jornada();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->jornada();
    }

    public function test_estados(): void
    {
        $jornada = $this->jornada();
        $jornada->ingreso_at = $this->hora('2026-12-21 17:05');

        $this->assertSame(EstadoJornada::EnCurso, $jornada->estado($this->hora('2026-12-22 03:30')));
        $this->assertSame(EstadoJornada::Incompleta, $jornada->estado($this->hora('2026-12-22 03:31')));

        $jornada->salida_at = $this->hora('2026-12-22 00:58');
        $this->assertSame(EstadoJornada::Completa, $jornada->estado($this->hora('2026-12-22 01:00')));

        $jornada->por_revisar = true;
        $this->assertSame(EstadoJornada::PorRevisar, $jornada->estado($this->hora('2026-12-22 01:00')));
    }

    public function test_jornada_vacia(): void
    {
        $jornada = $this->jornada();
        $this->assertTrue($jornada->estaVacia());

        $jornada->ingreso_at = $this->hora('2026-12-21 17:05');
        $this->assertFalse($jornada->estaVacia());
    }
}
