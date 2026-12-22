<?php

namespace App\Asistencia;

use Carbon\CarbonImmutable;

/** Horario concreto de una jornada, con fecha y hora completas en hora chilena. */
final readonly class HorarioJornada
{
    public function __construct(
        public CarbonImmutable $inicio,
        public CarbonImmutable $fin,
        public ?CarbonImmutable $extrasHasta,
        public int $toleranciaMin,
        public int $margenExtraMin,
    ) {}

    /** Devuelve null si se pide la ventana de extras y el turno no las tiene. */
    public function ventana(TipoMarca $tipo): ?Ventana
    {
        if ($tipo === TipoMarca::Extra) {
            return $this->extrasHasta === null ? null : $this->conTolerancia($this->fin, $this->extrasHasta);
        }

        return $this->conTolerancia($this->inicio, $this->fin);
    }

    public function ventanaTotal(): Ventana
    {
        return $this->conTolerancia($this->inicio, $this->extrasHasta ?? $this->fin);
    }

    private function conTolerancia(CarbonImmutable $desde, CarbonImmutable $hasta): Ventana
    {
        return new Ventana(
            $desde->subMinutes($this->toleranciaMin),
            $hasta->addMinutes($this->toleranciaMin),
        );
    }
}
