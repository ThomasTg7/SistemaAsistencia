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
            $puedeVer = auth()->user()?->can('historial.ver');
            return response()->json([
                'message' => $puedeVer ? 'Hay jornadas sin salida. Resuélvelas antes de continuar.' : 'Hay jornadas sin salida. Solicita su resolución a Administración.',
                'url_resolver' => $puedeVer ? self::urlResolver($filtros) : null,
            ], 409);
        }

        return self::comprobarCambios($cambios, $confirmados);
    }

    public static function comprobarCambios(int $cambios, int $confirmados): ?JsonResponse
    {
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
