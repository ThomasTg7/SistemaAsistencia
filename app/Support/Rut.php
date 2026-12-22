<?php

namespace App\Support;

final class Rut
{
    /** "12.345.678-k", "12345678k" y "12345678-K" se guardan y buscan como "12345678-K". */
    public static function normalizar(string $rut): string
    {
        $rut = mb_strtoupper(preg_replace('/[.\s]/u', '', $rut));

        return preg_replace('/^(\d{7,8})([\dK])$/', '$1-$2', $rut);
    }
}
