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

    /** Comprueba el dígito verificador de un RUT normalizado. */
    public static function valido(string $rut): bool
    {
        [$numero, $digito] = explode('-', $rut) + ['', ''];
        $suma = 0;
        foreach (array_reverse(str_split($numero)) as $i => $cifra) {
            $suma += (int) $cifra * ($i % 6 + 2);
        }

        return $digito === ['0', 'K', '9', '8', '7', '6', '5', '4', '3', '2', '1'][$suma % 11];
    }
}
