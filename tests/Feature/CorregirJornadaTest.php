<?php

namespace Tests\Feature;

use App\Asistencia\CorregirJornada;
use App\Asistencia\MarcaRechazada;
use App\Asistencia\OrigenMarca;
use App\Asistencia\RegistrarMarca;
use App\Asistencia\TipoMarca;
use App\Models\Correccion;
use App\Models\Jornada;
use App\Models\Marca;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;

class CorregirJornadaTest extends TestCase
{
    use CreaAsistencia, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearTrabajador($this->crearTurnoNoche($this->crearEmpresa()));
    }

    private function marcar(TipoMarca $tipo, string $hora): Jornada
    {
        return app(RegistrarMarca::class)->registrar('12345678-5', $tipo, $this->hora($hora), OrigenMarca::Qr)->jornada;
    }

    private function jornadaCompleta(): Jornada
    {
        $this->marcar(TipoMarca::Ingreso, '2026-12-21 17:05');
        $this->marcar(TipoMarca::Salida, '2026-12-22 00:58');

        return $this->marcar(TipoMarca::Extra, '2026-12-22 01:55');
    }

    private function corregir(Jornada $j, ?string $ingreso, ?string $salida, ?string $extra, string $motivo = 'Error de marcaje'): Jornada
    {
        $h = fn (?string $x) => $x === null ? null : $this->hora($x);

        return app(CorregirJornada::class)->corregir($j, $h($ingreso), $h($salida), $h($extra), $motivo, 'admin');
    }

    private function rechaza(string $mensaje, callable $accion): void
    {
        try {
            $accion();
        } catch (MarcaRechazada $e) {
            $this->assertSame($mensaje, $e->getMessage());
            $this->assertSame(0, Correccion::count());

            return;
        }
        $this->fail("Se esperaba rechazo: $mensaje");
    }

    public function test_cambiar_la_extra_recalcula_y_deja_rastro_sin_tocar_marcas(): void
    {
        $j = $this->corregir($this->jornadaCompleta(), '2026-12-21 17:05', '2026-12-22 00:58', '2026-12-22 02:55');

        $this->assertSame(2, $j->fresh()->horas_extra);
        $this->assertSame(3, Marca::count());
        $c = Correccion::sole();
        $this->assertSame(['horas_extras', '01:55', '02:55', 'Error de marcaje', 'admin'],
            [$c->campo, $c->valor_anterior->format('H:i'), $c->valor_nuevo->format('H:i'), $c->motivo, $c->usuario]);
    }

    public function test_quitar_la_extra_deja_cero_horas(): void
    {
        $j = $this->corregir($this->jornadaCompleta(), '2026-12-21 17:05', '2026-12-22 00:58', null);

        $this->assertSame(0, $j->horas_extra);
        $this->assertNull($j->extra_at);
        $this->assertFalse($j->por_revisar);
    }

    public function test_corregir_la_salida_automatica_la_deja_como_real(): void
    {
        $this->marcar(TipoMarca::Ingreso, '2026-12-21 17:05');
        $j = $this->marcar(TipoMarca::Extra, '2026-12-22 02:55');
        $j = $this->corregir($j, '2026-12-21 17:05', '2026-12-22 01:05', '2026-12-22 02:55');

        $this->assertFalse($j->salida_automatica);
    }

    public function test_por_revisar_se_quita_salvo_extra_de_cero_horas(): void
    {
        $this->marcar(TipoMarca::Ingreso, '2026-12-21 17:05');
        $j = $this->marcar(TipoMarca::Extra, '2026-12-22 00:45');
        $this->assertTrue($this->corregir($j, '2026-12-21 17:00', '2026-12-22 01:00', '2026-12-22 00:45')->por_revisar);
        $this->assertFalse($this->corregir($j, '2026-12-21 17:00', '2026-12-22 01:00', '2026-12-22 02:55')->por_revisar);
    }

    public function test_rechaza_datos_incoherentes(): void
    {
        $j = $this->jornadaCompleta();

        $this->rechaza('La salida no puede ser anterior al ingreso.', fn () => $this->corregir($j, '2026-12-21 18:00', '2026-12-21 17:00', null));
        $this->rechaza('Falta el ingreso.', fn () => $this->corregir($j, null, '2026-12-22 00:58', null));
        $this->rechaza('Falta la salida.', fn () => $this->corregir($j, '2026-12-21 17:05', null, '2026-12-22 02:55'));
        $this->rechaza('Escribe un motivo.', fn () => $this->corregir($j, '2026-12-21 17:06', '2026-12-22 00:58', null, ' '));
        $this->rechaza('La hora no corresponde a esa jornada.', fn () => $this->corregir($j, '2026-12-21 17:05', '2026-12-25 01:00', null));
        $this->rechaza('No hay cambios que guardar.', fn () => $this->corregir($j, '2026-12-21 17:05', '2026-12-22 00:58', '2026-12-22 01:55'));
        $this->assertSame(1, $j->fresh()->horas_extra);
    }

    public function test_anular_permite_volver_a_marcar(): void
    {
        $j = $this->corregir($this->jornadaCompleta(), null, null, null, 'Persona equivocada');

        $this->assertTrue($j->estaVacia());
        $this->assertSame(3, Marca::count());
        $this->assertSame(3, Correccion::count());

        $nueva = $this->marcar(TipoMarca::Ingreso, '2026-12-21 18:00');
        $this->assertSame($j->id, $nueva->id);
        $this->assertSame('18:00', $nueva->ingreso_at->format('H:i'));
    }
}
