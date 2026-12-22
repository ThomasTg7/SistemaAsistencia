<?php

namespace App\Personas;

use Illuminate\Support\Str;

/** Columnas del Excel de personas: título de la plantilla y otros títulos que también se reconocen. */
final class ColumnasPersona
{
    public const OBLIGATORIAS = ['empresa', 'turno', 'nombres', 'apellidos', 'rut', 'fecha_ingreso'];

    /** @var array<string, list<string>> El primer título es el de la plantilla. */
    private const TITULOS = [
        'empresa' => ['Empresa', 'Packing', 'Contratista'],
        'turno' => ['Turno'],
        'nombres' => ['Nombres', 'Nombre'],
        'apellidos' => ['Apellidos', 'Apellido'],
        'rut' => ['RUT', 'Run', 'Rut trabajador'],
        'fecha_ingreso' => ['Fecha de ingreso', 'Fecha ingreso', 'Ingreso', 'Fecha de inicio', 'Fecha contrato'],
        'numero_contacto' => ['Teléfono', 'Celular', 'Fono', 'Contacto', 'Número de contacto', 'Número contacto'],
        'domicilio' => ['Domicilio', 'Dirección'],
        'banco' => ['Banco'],
        'tipo_cuenta' => ['Tipo de cuenta', 'Tipo cuenta'],
        'numero_cuenta' => ['Número de cuenta', 'Número cuenta', 'N° cuenta', 'N° de cuenta', 'Nro cuenta', 'Cuenta'],
        'afp' => ['AFP'],
        'sistema_salud' => ['Salud', 'Sistema de salud', 'Previsión de salud'],
    ];

    /** @return array<string, string> Campo => título de la plantilla. */
    public static function titulos(): array
    {
        return array_map(fn (array $titulos) => $titulos[0], self::TITULOS);
    }

    /** Campo que corresponde a un título escrito a mano, o null si no se usa. */
    public static function campo(string $titulo): ?string
    {
        static $campos = null;
        if ($campos === null) {
            foreach (self::TITULOS as $campo => $titulos) {
                foreach ($titulos as $conocido) {
                    $campos[self::clave($conocido)] = $campo;
                }
            }
        }

        return $campos[self::clave($titulo)] ?? null;
    }

    /** Compara sin mayúsculas, tildes, espacios ni signos. */
    public static function clave(string $texto): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii(str_replace('°', '', $texto))));
    }
}
