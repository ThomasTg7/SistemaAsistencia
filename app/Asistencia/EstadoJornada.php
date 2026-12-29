<?php

namespace App\Asistencia;

enum EstadoJornada: string
{
    case EnCurso = 'en_curso';
    case Completa = 'completa';
    case Incompleta = 'incompleta';
    case Anulada = 'anulada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::EnCurso => 'En curso',
            self::Completa => 'Completa',
            self::Incompleta => 'Incompleta',
            self::Anulada => 'Anulada',
        };
    }
}
