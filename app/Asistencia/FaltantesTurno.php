<?php

namespace App\Asistencia;

use App\Models\Jornada;
use App\Models\Trabajador;
use App\Models\Turno;
use Illuminate\Support\Collection;

final class FaltantesTurno
{
    /**
     * @param  Collection<int, Jornada>|null  $jornadas
     * @return array{total: int, trabajadores: Collection<int, Trabajador>}
     */
    public static function consultar(Turno $turno, string $fecha, TipoMarca $tipo, ?Collection $jornadas = null): array
    {
        $personas = TurnoVigente::trabajadores($turno, $fecha);
        $marcadas = ($jornadas ?? Jornada::where('fecha', $fecha)->where('empresa_id', $turno->empresa_id)->whereNotNull('ingreso_at')
            ->whereIntegerInRaw('trabajador_id', $personas->modelKeys())->get())->keyBy('trabajador_id');

        $faltantes = $personas->filter(function (Trabajador $persona) use ($marcadas, $tipo) {
            $jornada = $marcadas->get($persona->id);

            return match ($tipo) {
                TipoMarca::Ingreso => $jornada === null,
                TipoMarca::Salida => $jornada !== null && $jornada->salida_at === null,
                TipoMarca::Extra => $jornada?->salida_at !== null && $jornada->extra_at === null,
            };
        });

        return ['total' => $personas->count(), 'trabajadores' => $faltantes->values()];
    }
}
