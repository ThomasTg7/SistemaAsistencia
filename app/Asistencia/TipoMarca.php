<?php

namespace App\Asistencia;

enum TipoMarca: string
{
    case Ingreso = 'ingreso';
    case Salida = 'salida';
    case Extra = 'horas_extras';
}
