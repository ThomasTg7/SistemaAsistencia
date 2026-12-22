<?php

namespace Tests\Unit;

use App\Asistencia\EjeTurnos;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class EjeTurnosTest extends TestCase
{
    private function hora(string $local): CarbonImmutable
    {
        return CarbonImmutable::parse($local, 'America/Santiago');
    }

    public function test_las_horas_pasadas_medianoche_siguen_contando(): void
    {
        $this->assertSame(17.5, EjeTurnos::hora('2026-12-21', $this->hora('2026-12-21 17:30')));
        $this->assertSame(25.0, EjeTurnos::hora('2026-12-21', $this->hora('2026-12-22 01:00')));
        $this->assertSame(-0.25, EjeTurnos::hora('2026-12-22', $this->hora('2026-12-21 23:45')));
    }

    public function test_ubica_las_horas_en_porcentaje(): void
    {
        $eje = EjeTurnos::para([8, 27]);

        $this->assertSame([6, 28], [$eje->desde, $eje->hasta]);
        $this->assertSame([0.0, 50.0, 100.0], [$eje->x(6), $eje->x(17), $eje->x(30)]);
        $this->assertSame([8 => '08:00', 16 => '16:00', 24 => 'medianoche'], $eje->etiquetas(8));
    }

    public function test_se_amplia_si_un_turno_no_cabe(): void
    {
        $eje = EjeTurnos::para([-0.25, 8, 30.5]);

        $this->assertSame([-1, 31], [$eje->desde, $eje->hasta]);
    }
}
