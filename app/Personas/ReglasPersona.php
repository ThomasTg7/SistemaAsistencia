<?php

namespace App\Personas;

use App\Asistencia\TurnoVigente;
use App\Support\Rut;
use Carbon\CarbonImmutable;
use Closure;

/** Reglas de los datos de una persona, iguales para el formulario y para el Excel. */
final class ReglasPersona
{
    public const MENSAJES = [
        'rut.regex' => 'Escribe el RUT como 12.345.678-5.',
        'fecha_ingreso.date' => 'La fecha de ingreso no es válida. Escríbela como 31/12/2026.',
        'banco_otro.required_if' => 'Escribe el nombre del banco o elige «Sin indicar».',
        'numero_contacto.regex' => 'El teléfono solo admite números, espacios, +, guiones y paréntesis.',
        'numero_cuenta.regex' => 'El número de cuenta solo admite números, espacios y guiones.',
    ];

    public const BANCO_OTRO = 'required_if:banco,Otro|nullable|string|max:100';

    private const INGRESO_DESDE = '1950-01-01';

    /** @return array<string, mixed> */
    public static function datos(): array
    {
        return [
            'nombres' => 'required|string|max:255',
            'apellidos' => 'required|string|max:255',
            'fecha_ingreso' => self::fechaIngreso(),
            'banco' => 'nullable|string|max:100',
            'tipo_cuenta' => 'nullable|string|max:50',
            'numero_cuenta' => ['nullable', 'string', 'max:50', 'regex:/^(?=.*\d)[\d\s-]+$/'],
            'numero_contacto' => ['nullable', 'string', 'max:20', 'regex:/^(?=.*\d)[\d\s+()-]+$/'],
            'domicilio' => 'nullable|string|max:255',
            'afp' => 'nullable|string|max:100',
            'sistema_salud' => 'nullable|in:FONASA,ISAPRE',
        ];
    }

    /** @return array{string, string} Primera y última fecha de ingreso que se aceptan. */
    public static function limitesIngreso(): array
    {
        return [self::INGRESO_DESDE, CarbonImmutable::parse(TurnoVigente::hoy())->addYearNoOverflow()->toDateString()];
    }

    /** @return list<mixed> Evita años mal escritos, como 1026 o 2062. */
    public static function fechaIngreso(string $formato = 'date'): array
    {
        return ['bail', 'required', $formato, function (string $campo, mixed $fecha, Closure $fallar) {
            [$desde, $hasta] = array_map(CarbonImmutable::parse(...), self::limitesIngreso());
            if (! CarbonImmutable::parse($fecha)->startOfDay()->between($desde, $hasta)) {
                $fallar("La fecha de ingreso debe estar entre {$desde->format('d/m/Y')} y {$hasta->format('d/m/Y')}.");
            }
        }];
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
