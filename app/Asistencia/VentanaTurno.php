<?php

namespace App\Asistencia;

use Carbon\CarbonImmutable;

/** Convierte las horas de un turno y una fecha en un horario concreto. */
final class VentanaTurno
{
    public const ZONA = 'America/Santiago';

    public static function paraFecha(
        string $entrada,
        string $salida,
        ?string $extrasHasta,
        int $toleranciaMin,
        int $margenExtraMin,
        string $fecha,
    ): HorarioJornada {
        $inicio = CarbonImmutable::parse($fecha, self::ZONA)->setTimeFromTimeString($entrada);
        $fin = self::siguiente($inicio, $salida);

        return new HorarioJornada(
            $inicio,
            $fin,
            $extrasHasta === null ? null : self::siguiente($fin, $extrasHasta),
            $toleranciaMin,
            $margenExtraMin,
        );
    }

    /** @return list<string> Errores del turno; vacío si es válido. */
    public static function validar(string $entrada, string $salida, ?string $extrasHasta, int $toleranciaMin): array
    {
        // Fecha sin cambio de hora, para medir siempre días de 24 horas.
        $h = self::paraFecha($entrada, $salida, $extrasHasta, $toleranciaMin, 0, '2026-01-15');

        if ($h->inicio->format('H:i') === $h->fin->format('H:i')) {
            return ['La entrada y la salida no pueden ser iguales.'];
        }
        if ($h->extrasHasta?->format('H:i') === $h->fin->format('H:i')) {
            return ['Las horas extra deben terminar después de la salida.'];
        }

        $total = $h->ventanaTotal();
        if ($total->desde->addDay() <= $total->hasta) {
            return ['El turno, con extras y tolerancia, debe durar menos de 24 horas.'];
        }

        return [];
    }

    /**
     * Primera ocurrencia de la hora después de la base. Se fija la hora de reloj
     * en vez de sumar 24 horas, porque en el cambio de hora el día no dura 24.
     */
    private static function siguiente(CarbonImmutable $base, string $hora): CarbonImmutable
    {
        $mismoDia = $base->setTimeFromTimeString($hora);

        return $mismoDia > $base ? $mismoDia : $base->addDay()->setTimeFromTimeString($hora);
    }
}
