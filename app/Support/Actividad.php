<?php

namespace App\Support;

use App\Models\Empresa;
use Illuminate\Support\Facades\DB;

final class Actividad
{
    /** Solo metadatos explícitos de la operación. Nunca pasar el formulario completo. */
    public static function registrar(string $accion, ?object $recurso = null, array $datos = [], ?int $empresaId = null): void
    {
        DB::table('actividad')->insert([
            'fecha' => now('UTC'),
            'usuario' => auth()->id(),
            'accion' => $accion,
            'recurso' => $recurso ? class_basename($recurso) : null,
            'referencia' => $recurso?->getKey(),
            'empresa_id' => $empresaId ?? ($recurso instanceof Empresa ? $recurso->id : ($recurso->empresa_id ?? null)),
            'datos' => json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
    }
}
