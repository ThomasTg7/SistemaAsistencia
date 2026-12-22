<?php

namespace Tests\Unit;

use App\Asistencia\HorarioJornada;
use App\Asistencia\TipoMarca;
use App\Asistencia\VentanaTurno;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class VentanaTurnoTest extends TestCase
{
    private function noche(string $fecha = '2026-12-21'): HorarioJornada
    {
        return VentanaTurno::paraFecha('17:00', '01:00', '03:00', 30, 10, $fecha);
    }

    private function hora(string $local): CarbonImmutable
    {
        return CarbonImmutable::parse($local, 'America/Santiago');
    }

    public function test_turno_noche_termina_al_dia_siguiente(): void
    {
        $h = $this->noche();

        $this->assertSame('2026-12-21 17:00', $h->inicio->format('Y-m-d H:i'));
        $this->assertSame('2026-12-22 01:00', $h->fin->format('Y-m-d H:i'));
        $this->assertSame('2026-12-22 03:00', $h->extrasHasta->format('Y-m-d H:i'));
    }

    public function test_ventanas_del_turno_noche_incluyen_tolerancia(): void
    {
        $h = $this->noche();

        $this->assertSame('2026-12-21 16:30', $h->ventana(TipoMarca::Ingreso)->desde->format('Y-m-d H:i'));
        $this->assertSame('2026-12-22 01:30', $h->ventana(TipoMarca::Ingreso)->hasta->format('Y-m-d H:i'));
        $this->assertSame('2026-12-21 16:30', $h->ventana(TipoMarca::Salida)->desde->format('Y-m-d H:i'));
        $this->assertSame('2026-12-22 01:30', $h->ventana(TipoMarca::Salida)->hasta->format('Y-m-d H:i'));
        $this->assertSame('2026-12-22 00:30', $h->ventana(TipoMarca::Extra)->desde->format('Y-m-d H:i'));
        $this->assertSame('2026-12-22 03:30', $h->ventana(TipoMarca::Extra)->hasta->format('Y-m-d H:i'));
        $this->assertSame('2026-12-21 16:30', $h->ventanaTotal()->desde->format('Y-m-d H:i'));
        $this->assertSame('2026-12-22 03:30', $h->ventanaTotal()->hasta->format('Y-m-d H:i'));
    }

    public function test_turno_dia_sin_extras_no_tiene_ventana_extra(): void
    {
        $h = VentanaTurno::paraFecha('07:00', '16:00', null, 30, 10, '2026-12-21');

        $this->assertNull($h->ventana(TipoMarca::Extra));
        $this->assertSame('2026-12-21 16:30', $h->ventanaTotal()->hasta->format('Y-m-d H:i'));
    }

    public function test_solo_las_extras_cruzan_medianoche(): void
    {
        $h = VentanaTurno::paraFecha('15:00', '23:30', '01:30', 30, 10, '2026-12-21');

        $this->assertSame('2026-12-21 23:30', $h->fin->format('Y-m-d H:i'));
        $this->assertSame('2026-12-22 01:30', $h->extrasHasta->format('Y-m-d H:i'));
    }

    public function test_fin_de_mes_y_de_anio(): void
    {
        $this->assertSame('2027-01-01 01:00', $this->noche('2026-12-31')->fin->format('Y-m-d H:i'));
        $this->assertSame('2027-03-01 01:00', $this->noche('2027-02-28')->fin->format('Y-m-d H:i'));
    }

    public function test_acepta_horas_con_segundos_como_las_entrega_mysql(): void
    {
        $h = VentanaTurno::paraFecha('17:00:00', '01:00:00', '03:00:00', 30, 10, '2026-12-21');

        $this->assertSame('2026-12-22 03:00:00', $h->extrasHasta->format('Y-m-d H:i:s'));
    }

    public function test_limites_incluidos_con_precision_de_minutos(): void
    {
        $v = $this->noche()->ventana(TipoMarca::Salida);

        $this->assertFalse($v->contiene($this->hora('2026-12-21 16:29:59')));
        $this->assertTrue($v->contiene($this->hora('2026-12-21 16:30:00')));
        $this->assertTrue($v->contiene($this->hora('2026-12-22 01:30:45')));
        $this->assertFalse($v->contiene($this->hora('2026-12-22 01:31:00')));
    }

    public function test_reconoce_la_marca_aunque_venga_en_utc(): void
    {
        $utc = $this->hora('2026-12-22 00:50')->utc();

        $this->assertTrue($this->noche()->ventana(TipoMarca::Ingreso)->contiene($utc));
    }

    public function test_validar_acepta_los_turnos_comunes(): void
    {
        $this->assertSame([], VentanaTurno::validar('07:00', '16:00', null, 30));
        $this->assertSame([], VentanaTurno::validar('17:00', '01:00', '03:00', 30));
    }

    public function test_validar_rechaza_entrada_y_salida_iguales(): void
    {
        $this->assertCount(1, VentanaTurno::validar('07:00', '07:00', null, 30));
    }

    public function test_validar_rechaza_ventana_de_24_horas(): void
    {
        $this->assertCount(1, VentanaTurno::validar('07:00', '06:00', null, 30));
        $this->assertSame([], VentanaTurno::validar('07:00', '05:59', null, 30));
    }

    public function test_validar_rechaza_extras_iguales_a_la_salida(): void
    {
        $this->assertCount(1, VentanaTurno::validar('17:00', '01:00', '01:00', 30));
    }
}
