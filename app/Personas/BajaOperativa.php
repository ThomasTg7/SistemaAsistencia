<?php

namespace App\Personas;

use App\Models\Jornada;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

final class BajaOperativa
{
    public static function jornadasAbiertas(): Builder
    {
        return Jornada::query()->whereNotNull('ingreso_at')->whereNull('salida_at');
    }

    /** Se debe ejecutar con el trabajador o la empresa bloqueados. */
    public static function comprobar(Builder $jornadas, array $filtros, int $cambios, int $confirmados): ?JsonResponse
    {
        if ($jornadas->lockForUpdate()->first(['id']) !== null) {
            return response()->json([
                'message' => 'Hay jornadas sin salida. Resuélvelas antes de continuar.',
                'url_resolver' => self::urlResolver($filtros),
            ], 409);
        }

        if ($cambios !== $confirmados) {
            return response()->json([
                'message' => 'Revisa y confirma los cambios de turno futuros antes de continuar.',
                'cambios_futuros' => $cambios,
            ], 409);
        }

        return null;
    }

    public static function urlResolver(array $filtros): string
    {
        return route('historial.index', $filtros + ['todos' => 1, 'sin_salida' => 1]);
    }
}
