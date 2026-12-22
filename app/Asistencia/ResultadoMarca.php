<?php

namespace App\Asistencia;

use App\Models\Jornada;

final readonly class ResultadoMarca
{
    public function __construct(
        public Jornada $jornada,
        public TipoMarca $tipo,
        public bool $salidaAutomatica,
        public string $mensaje,
    ) {}
}
