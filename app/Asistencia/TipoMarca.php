<?php

namespace App\Asistencia;

enum TipoMarca: string
{
    case Ingreso = 'ingreso';
    case Salida = 'salida';
    case Extra = 'horas_extras';

    public function etiqueta(): string
    {
        return $this === self::Extra ? 'Extra' : ucfirst($this->value);
    }
}
