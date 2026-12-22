<?php

namespace App\Asistencia;

enum OrigenMarca: string
{
    case Qr = 'qr';
    case Rut = 'rut';
    case Manual = 'manual';
    case Automatica = 'automatica';
}
