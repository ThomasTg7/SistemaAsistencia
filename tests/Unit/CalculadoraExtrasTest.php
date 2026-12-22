<?php

namespace Tests\Unit;

use App\Asistencia\CalculadoraExtras;
use App\Asistencia\VentanaTurno;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CalculadoraExtrasTest extends TestCase
{
    /** @return array<string, array{string, int}> */
    public static function marcas(): array
    {
        return [
            'antes de la salida' => ['00:45', 0],
            'media hora' => ['01:30', 0],
            'un minuto antes del margen' => ['01:49', 0],
            'justo en el margen' => ['01:50', 1],
            'segundos ignorados' => ['01:49:59', 0],
            'casi una hora' => ['01:55', 1],
            'hora y media' => ['02:30', 1],
            'justo en el margen de la segunda' => ['02:50', 2],
            'casi dos horas' => ['02:55', 2],
            'pasado el tope' => ['03:20', 2],
        ];
    }

    #[DataProvider('marcas')]
    public function test_horas_del_turno_noche(string $hora, int $esperadas): void
    {
        $h = VentanaTurno::paraFecha('17:00', '01:00', '03:00', 30, 10, '2026-12-21');

        $this->assertSame($esperadas, CalculadoraExtras::horas($h, CarbonImmutable::parse("2026-12-22 $hora", 'America/Santiago')));
    }

    public function test_cambio_de_hora_no_altera_las_extras(): void
    {
        foreach (['2027-04-03' => '2027-04-04', '2027-09-04' => '2027-09-05'] as $sabado => $domingo) {
            $h = VentanaTurno::paraFecha('17:00', '01:00', '03:00', 30, 10, $sabado);

            $this->assertSame(2, CalculadoraExtras::horas($h, CarbonImmutable::parse("$domingo 02:55", 'America/Santiago')), $sabado);
        }
    }

    public function test_el_margen_no_supera_el_tope_de_extras(): void
    {
        $h = VentanaTurno::paraFecha('17:00', '01:00', '02:00', 30, 10, '2026-12-21');

        $this->assertSame(1, CalculadoraExtras::horas($h, CarbonImmutable::parse('2026-12-22 02:30', 'America/Santiago')));
    }

    public function test_turno_sin_extras_da_cero(): void
    {
        $h = VentanaTurno::paraFecha('07:00', '16:00', null, 30, 10, '2026-12-21');

        $this->assertSame(0, CalculadoraExtras::horas($h, CarbonImmutable::parse('2026-12-21 18:00', 'America/Santiago')));
    }
}
