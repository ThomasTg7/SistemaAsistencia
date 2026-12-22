<?php

namespace App\Asistencia;

use Carbon\CarbonImmutable;

/** Rango de tiempo con ambos límites incluidos y precisión de minutos. */
final readonly class Ventana
{
    public function __construct(
        public CarbonImmutable $desde,
        public CarbonImmutable $hasta,
    ) {}

    public function contiene(CarbonImmutable $momento): bool
    {
        $minuto = $momento->startOfMinute();

        return $minuto >= $this->desde && $minuto <= $this->hasta;
    }
}
