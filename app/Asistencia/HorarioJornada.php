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
    ) {}

    /** Devuelve null si se pide la ventana de extras y el turno no las tiene. */
    public function ventana(TipoMarca $tipo): ?Ventana
    {
        if ($tipo === TipoMarca::Extra) {
            return $this->extrasHasta === null ? null : $this->conTolerancia($this->fin, $this->extrasHasta);
        }

        $ventana = $this->conTolerancia($this->inicio, $this->fin);

        // Con el turno terminado ya no se puede ingresar; la tolerancia final es solo para salir.
        return $tipo === TipoMarca::Ingreso ? new Ventana($ventana->desde, $this->fin) : $ventana;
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
