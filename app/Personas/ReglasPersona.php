<?php

namespace App\Personas;

use App\Support\Rut;
use Closure;

/** Reglas de los datos de una persona, iguales para el formulario y para el Excel. */
final class ReglasPersona
{
    public const MENSAJES = [
        'rut.regex' => 'Escribe el RUT como 12.345.678-5.',
        'fecha_ingreso.date' => 'La fecha de ingreso no es válida. Escríbela como 31/12/2026.',
    ];

    /** @return array<string, mixed> */
    public static function datos(): array
    {
        return [
            'nombres' => 'required|string|max:255',
            'apellidos' => 'required|string|max:255',
            'fecha_ingreso' => 'required|date',
            'banco' => 'nullable|string|max:100',
            'tipo_cuenta' => 'nullable|string|max:50',
            'numero_cuenta' => 'nullable|string|max:50',
            'numero_contacto' => 'nullable|string|max:20',
            'domicilio' => 'nullable|string|max:255',
            'afp' => 'nullable|string|max:100',
            'sistema_salud' => 'nullable|in:FONASA,ISAPRE',
        ];
    }

    /** @return list<mixed> El RUT ya debe venir normalizado. */
    public static function rut(): array
    {
        return ['bail', 'required', 'regex:/^\d{1,2}\.\d{3}\.\d{3}-[\dK]$/', function (string $campo, mixed $rut, Closure $fallar) {
            if (! Rut::valido($rut)) {
                $fallar("El RUT $rut no es válido. Revisa el dígito verificador.");
            }
        }];
    }
}
