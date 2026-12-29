<?php

namespace App\Asistencia;

use DomainException;

/** Rechazo por reglas de negocio. El mensaje es apto para mostrar al usuario. */
final class MarcaRechazada extends DomainException
{
    /** @param ?string $porConfirmar Nombre de la persona, si la marca se acepta al confirmarla. */
    public function __construct(
        string $mensaje,
        public readonly bool $fueraDeVentana = false,
        public readonly ?string $porConfirmar = null,
    ) {
        parent::__construct($mensaje);
    }
}
