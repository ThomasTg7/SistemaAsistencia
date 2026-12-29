<?php

namespace App\Personas;

use App\Asistencia\TurnoVigente;
use App\Models\Empresa;
use App\Models\Trabajador;
use App\Models\Turno;
use App\Support\Actividad;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OperarPersonas
{
    public const YA_ES_HABITUAL = 'Ese ya es su turno habitual.';

    public static function reactivar(Trabajador $persona, string $fechaIngreso): void
    {
        DB::transaction(function () use ($persona, $fechaIngreso) {
            $persona = self::bloquear($persona->id);
            if ($persona->activo) {
                return;
            }
            $empresa = Empresa::whereKey($persona->empresa_id)->sharedLock()->firstOrFail();
            if (! $empresa->is_active) {
                self::rechazar('Reactiva la empresa antes de reactivar a esta persona.');
            }
            $ultimoRetiro = $persona->periodosActividad()->latest('id')->firstOrFail()->fecha_retiro->toDateString();
            if ($fechaIngreso < $ultimoRetiro) {
                throw ValidationException::withMessages(['fecha_ingreso' => 'El reingreso debe ocurrir el mismo día del último retiro o después.']);
            }

            $persona->periodosActividad()->create(['fecha_ingreso' => $fechaIngreso]);
            $persona->forceFill(['activo' => true])->save();
            Actividad::registrar('personas.reactivar', $persona, ['fecha_ingreso' => $fechaIngreso], $persona->empresa_id);
        });
    }

    public static function baja(Trabajador $persona, int $confirmarCambios): void
    {
        DB::transaction(function () use ($persona, $confirmarCambios) {
            $persona = self::bloquear($persona->id);
            if (! $persona->activo) {
                return;
            }
            Empresa::whereKey($persona->empresa_id)->sharedLock()->firstOrFail();
            $hoy = TurnoVigente::hoy();
            $cambios = self::cambiosProgramados($persona)->count();
            $bloqueo = BajaOperativa::comprobarCambios($cambios, $confirmarCambios);
            if ($bloqueo !== null) {
                throw new HttpResponseException($bloqueo);
            }

            $periodo = $persona->periodosActividad()->whereNull('fecha_retiro')->sole();
            $retiro = max($hoy, $periodo->fecha_ingreso->toDateString());
            $periodo->update(['fecha_retiro' => $retiro]);
            $persona->forceFill(['activo' => false])->save();
            Actividad::registrar('personas.baja', $persona, ['fecha_retiro' => $retiro], $persona->empresa_id);
        }, 3);
    }

    /** La persona debe estar bloqueada hasta completar también los demás cambios de la operación. */
    public static function asignarTurno(Trabajador $persona, int $empresaId, int $turnoId, int $confirmarCambios): void
    {
        $origen = $persona->empresa_id;
        $turnoAnterior = $persona->turno_id;
        $empresas = Empresa::whereKey([$origen, $empresaId])->orderBy('id')->sharedLock()->get()->keyBy('id');
        abort_unless($empresas->has($origen) && $empresas->has($empresaId), 404);
        if (! $empresas[$empresaId]->is_active) {
            throw ValidationException::withMessages(['empresa_id' => 'La empresa de destino debe estar activa.']);
        }
        $turno = self::turnoActivo($empresaId, $turnoId);
        if ($origen === $empresaId && $turnoAnterior === $turno->id) {
            return;
        }

        $cancelados = 0;
        if ($origen !== $empresaId) {
            $pendientes = self::cambiosIncompatibles($persona, $empresaId);
            $cancelados = (clone $pendientes)->count();
            self::comprobarJornadasYCambios($persona, $cancelados, $confirmarCambios);
            $pendientes->delete();
        }
        $persona->update(['empresa_id' => $empresaId, 'turno_id' => $turno->id]);
        Actividad::registrar($origen === $empresaId ? 'personas.turno_habitual' : 'personas.trasladar', $persona, [
            'empresa_anterior' => $origen,
            'turno_anterior' => $turnoAnterior,
            'turno_id' => $turno->id,
            'cambios_cancelados' => $cancelados,
        ], $empresaId);
    }

    public static function programarTurno(Trabajador $persona, string $fecha, int $turnoId): void
    {
        $empresa = Empresa::whereKey($persona->empresa_id)->sharedLock()->firstOrFail();
        if (! $persona->activo || ! $empresa->is_active) {
            self::rechazar('La persona y su empresa deben estar activas.');
        }
        $turno = self::turnoActivo($empresa->id, $turnoId);
        if ($turno->id === $persona->turno_id) {
            self::rechazar(self::YA_ES_HABITUAL, estado: 422);
        }
        if ($persona->jornadas()->withoutGlobalScope('empresa')->where('fecha', $fecha)->whereNotNull('ingreso_at')->exists()) {
            self::rechazar('Esa fecha ya tiene asistencia registrada.', estado: 422);
        }
        if (! $persona->periodosActividad()->incluye($fecha)->whereNull('fecha_retiro')->exists()) {
            self::rechazar('La fecha queda fuera del período vigente de la persona.', estado: 422);
        }

        $cambio = $persona->cambiosTurno()->updateOrCreate(['fecha' => $fecha], ['turno_id' => $turno->id]);
        if ($cambio->wasRecentlyCreated || $cambio->wasChanged()) {
            Actividad::registrar('personas.turno_excepcional', $cambio, [
                'fecha' => $fecha, 'turno_id' => $turno->id,
            ], $empresa->id);
        }
    }

    public static function cambiosIncompatibles(Trabajador $persona, int $destino): Builder
    {
        return self::cambiosPendientes($persona)
            ->whereHas('turno', fn ($q) => $q->withoutGlobalScope('empresa')->where('empresa_id', '!=', $destino));
    }

    public static function cambiosProgramados(Trabajador $persona): Builder
    {
        return self::cambiosPendientes($persona)
            ->whereHas('turno', fn ($q) => $q->where('empresa_id', $persona->empresa_id));
    }

    private static function cambiosPendientes(Trabajador $persona): Builder
    {
        $asistencias = $persona->jornadas()->withoutGlobalScope('empresa')->whereNotNull('ingreso_at')->select('fecha');

        return $persona->cambiosTurno()->getQuery()
            ->where('fecha', '>=', TurnoVigente::hoy())
            ->whereNotIn('fecha', $asistencias);
    }

    public static function turnoActivo(int $empresa, int $turno): Turno
    {
        $turno = Turno::whereKey($turno)->where('empresa_id', $empresa)->where('activo', true)->sharedLock()->first();
        if ($turno === null) {
            throw ValidationException::withMessages(['turno_id' => 'Elige un turno activo de la empresa.']);
        }

        return $turno;
    }

    public static function bloquear(int $id): Trabajador
    {
        return Trabajador::select(Trabajador::CAMPOS_OPERATIVOS)->lockForUpdate()->findOrFail($id);
    }

    private static function comprobarJornadasYCambios(Trabajador $persona, int $cambios, int $confirmados): void
    {
        $bloqueo = BajaOperativa::comprobar(
            BajaOperativa::jornadasAbiertas()->withoutGlobalScope('empresa')->where('trabajador_id', $persona->id),
            ['rut' => $persona->rut],
            $cambios,
            $confirmados,
        );
        if ($bloqueo !== null) {
            throw new HttpResponseException($bloqueo);
        }
    }

    private static function rechazar(string $mensaje, int $estado = 409): never
    {
        throw new HttpResponseException(response()->json(['message' => $mensaje], $estado));
    }
}
