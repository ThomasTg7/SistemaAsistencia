<?php

namespace App\Asistencia;

enum OrigenMarca: string
{
    case Qr = 'qr';
    case Rut = 'rut';
    case Manual = 'manual';
    case Automatica = 'automatica';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Qr => 'Con credencial',
            self::Rut => 'Con RUT',
            self::Manual => 'Ingresado a mano',
            self::Automatica => 'Completada por el sistema',
        };
    }
}
