<?php

namespace App\Asistencia;

use Carbon\CarbonImmutable;

final class CalculadoraExtras
{
    /** Horas extra completas desde el fin programado del turno hasta la marca, con tope. */
    public static function horas(HorarioJornada $horario, CarbonImmutable $marca): int
    {
        if ($horario->extrasHasta === null) {
            return 0;
        }

        $hasta = $marca->startOfMinute()->min($horario->extrasHasta);
        $minutos = intdiv($hasta->getTimestamp() - $horario->fin->getTimestamp(), 60);

        return max(0, intdiv($minutos + $horario->margenExtraMin, 60));
    }
}
