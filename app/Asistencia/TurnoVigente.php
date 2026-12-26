<?php

namespace App\Asistencia;

use App\Models\Trabajador;
use App\Models\Turno;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Qué turno corresponde a cada trabajador en cada fecha. */
final class TurnoVigente
{
    /** Cambio puntual de esa fecha o, si no hay, el turno habitual. */
    public static function para(Trabajador $trabajador, string $fecha): ?Turno
    {
        return $trabajador->cambiosTurno()->where('fecha', $fecha)->first()?->turno
            ?? $trabajador->turnoHabitual;
    }

    /** Fecha de la jornada abierta: ayer o mañana si su ventana contiene la hora; si no, hoy. */
    public static function fecha(Turno $turno, CarbonImmutable $ahora): string
    {
        $local = $ahora->setTimezone(VentanaTurno::ZONA);

        foreach ([$local->subDay(), $local, $local->addDay()] as $dia) {
            if ($turno->horarioPara($dia->toDateString())->ventanaTotal()->contiene($local)) {
                return $dia->toDateString();
            }
        }

        return $local->toDateString();
    }

    /** Hoy, en hora chilena: desde aquí un cambio puntual sigue pendiente. */
    public static function hoy(): string
    {
        return CarbonImmutable::now(VentanaTurno::ZONA)->toDateString();
    }

    /** @return Collection<int, Trabajador> Trabajadores que cumplen el turno en esa fecha. */
    public static function trabajadores(Turno $turno, string $fecha): Collection
    {
        return Trabajador::query()
            ->activos()->enPeriodo($fecha)
            ->where('empresa_id', $turno->empresa_id)
            ->whereRelation('empresa', 'is_active', true)
            ->where(fn ($q) => $q
                ->where(fn ($habitual) => $habitual->where('turno_id', $turno->id)
                    ->whereDoesntHave('cambiosTurno', fn ($c) => $c->where('fecha', $fecha)))
                ->orWhereHas('cambiosTurno', fn ($c) => $c->where('fecha', $fecha)->where('turno_id', $turno->id)))
            ->orderBy('apellidos')->orderBy('nombres')->orderBy('id')
            ->get();
    }
}
