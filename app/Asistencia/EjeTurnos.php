<?php

namespace App\Asistencia;

use Carbon\CarbonImmutable;

/**
 * Eje horizontal de las franjas de turno. Las horas se cuentan desde las 00:00 del día
 * en que comenzó el turno: la 01:00 del día siguiente es 25.
 */
final readonly class EjeTurnos
{
    private function __construct(public int $desde, public int $hasta) {}

    /** De 06:00 a 04:00 del día siguiente; se amplía si alguna hora queda fuera. */
    public static function para(iterable $horas): self
    {
        $horas = collect($horas)->filter(fn ($h) => $h !== null);

        return new self(
            (int) floor(min(6, $horas->min() ?? 6)),
            (int) ceil(max(28, $horas->max() ?? 28)),
        );
    }

    /** Usa la hora de reloj, para que el cambio de hora no desplace las franjas. */
    public static function hora(string $fecha, CarbonImmutable $momento): float
    {
        $dias = CarbonImmutable::parse($fecha, 'UTC')->diffInDays(CarbonImmutable::parse($momento->toDateString(), 'UTC'));

        return (float) ($dias * 24 + $momento->hour + $momento->minute / 60);
    }

    /** Posición en porcentaje, sin salirse del eje. */
    public function x(float $hora): float
    {
        return round((max($this->desde, min($this->hasta, $hora)) - $this->desde) / ($this->hasta - $this->desde) * 100, 2);
    }

    /** @return array<int, string> */
    public function etiquetas(int $cada = 4): array
    {
        $etiquetas = [];
        for ($h = (int) ceil(($this->desde + 1) / $cada) * $cada; $h < $this->hasta - 1; $h += $cada) {
            $etiquetas[$h] = $h % 24 === 0 ? 'medianoche' : sprintf('%02d:00', ($h + 24) % 24);
        }

        return $etiquetas;
    }
}
