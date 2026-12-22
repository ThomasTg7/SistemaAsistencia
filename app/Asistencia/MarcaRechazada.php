<?php

namespace App\Asistencia;

use DomainException;

/** Rechazo por reglas de negocio. El mensaje es apto para mostrar al usuario. */
final class MarcaRechazada extends DomainException
{
    public function __construct(string $mensaje, public readonly bool $fueraDeVentana = false)
    {
        parent::__construct($mensaje);
    }
}
