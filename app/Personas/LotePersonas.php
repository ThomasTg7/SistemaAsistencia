<?php

namespace App\Personas;

use App\Models\Empresa;
use App\Models\Trabajador;
use App\Models\Turno;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class LotePersonas
{
    public const ACCIONES = [
        'baja' => ['Dar de baja', ['personas.estado']],
        'reactivar' => ['Reactivar', ['personas.estado']],
        'turno_habitual' => ['Cambiar turno habitual', ['personas.turnos']],
        'turno_fecha' => ['Cambiar turno por fecha', ['personas.turnos']],
        'trasladar' => ['Trasladar de empresa', ['personas.turnos', 'personas.editar']],
        'imprimir' => ['Imprimir credenciales', ['personas.credenciales']],
        'descargar' => ['Descargar credenciales QR', ['personas.credenciales']],
    ];

    public static function accionesPermitidas(): array
    {
        return array_filter(self::ACCIONES, fn (array $accion) => Gate::allows($accion[1]));
    }

    /** Obtiene la selección autorizada y la bloquea en el mismo orden antes de confirmar. */
    public static function personas(array $ids, bool $bloquear = false): Collection
    {
        $consulta = Trabajador::select(Trabajador::CAMPOS_OPERATIVOS)->whereKey($ids)->orderBy('id');
        $personas = ($bloquear ? $consulta->lockForUpdate() : $consulta)->get();
        abort_unless($personas->count() === count($ids), 404);

        return $personas;
    }

    public static function analizar(Collection $personas, string $accion, array $datos, bool $bloquear = false): array
    {
        $destino = $datos['empresa_id'] ?? null;
        $empresas = Empresa::whereKey($personas->pluck('empresa_id')->push($destino)->filter()->unique()->values()->all())->orderBy('id');
        $empresas = ($bloquear ? $empresas->sharedLock() : $empresas)->get()->keyBy('id');
        if ($accion === 'trasladar' && ! $empresas->has($destino)) {
            abort(404);
        }

        $turno = null;
        if (isset($datos['turno_id'])) {
            $turnos = Turno::whereKey($datos['turno_id'])->where('activo', true);
            $turno = ($bloquear ? $turnos->sharedLock() : $turnos)->first();
            if ($turno === null) {
                throw ValidationException::withMessages(['turno_id' => 'Elige un turno activo disponible.']);
            }
        }

        $foto = [];
        $conflictos = [];
        $cambios = 0;
        foreach ($personas as $persona) {
            $empresa = $empresas->get($persona->empresa_id);
            abort_unless($empresa !== null, 404);
            $persona->setRelation('empresa', $empresa);
            $empresaDestino = $destino === null ? null : $empresas->get($destino);
            [$error, $pendientes, $resolver] = self::revisar($persona, $accion, $datos, $turno, $empresaDestino) + [2 => null];
            if ($error !== null) {
                $conflictos[] = ['id' => $persona->id, 'nombre' => $persona->nombre_completo, 'mensaje' => $error, 'url_resolver' => $resolver];
            }
            $foto[$persona->id] = [
                'empresa_id' => $empresa->id,
                'turno_id' => $persona->turno_id,
                'activo' => $persona->activo,
                'pendientes' => $pendientes,
            ];
            if (in_array($accion, ['baja', 'reactivar', 'turno_fecha'], true)) {
                $periodo = $persona->periodosActividad()->latest('id')->firstOrFail();
                $foto[$persona->id]['periodo'] = [
                    $periodo->id, $periodo->fecha_ingreso->toDateString(), $periodo->fecha_retiro?->toDateString(),
                ];
            }
            $cambios += count($pendientes);
        }

        return ['foto' => $foto, 'conflictos' => $conflictos, 'cambios_futuros' => $cambios];
    }

    public static function aplicar(Collection $personas, array $lote): void
    {
        $datos = $lote['datos'];
        foreach ($personas as $persona) {
            $confirmados = count($lote['foto'][$persona->id]['pendientes']);
            match ($lote['accion']) {
                'baja' => OperarPersonas::baja($persona, $confirmados),
                'reactivar' => OperarPersonas::reactivar($persona, $datos['fecha_ingreso']),
                'turno_habitual' => OperarPersonas::asignarTurno($persona, $persona->empresa_id, $datos['turno_id'], 0),
                'turno_fecha' => OperarPersonas::programarTurno($persona, $datos['fecha'], $datos['turno_id']),
                'trasladar' => OperarPersonas::asignarTurno($persona, $datos['empresa_id'], $datos['turno_id'], $confirmados),
            };
        }
    }

    private static function revisar(Trabajador $persona, string $accion, array $datos, ?Turno $turno, ?Empresa $destino): array
    {
        $pendientes = [];
        if ($accion === 'baja' || $accion === 'trasladar') {
            $mismaEmpresa = $accion === 'trasladar' && $persona->empresa_id === $destino->id;
            if ($mismaEmpresa) {
                return ['La persona ya pertenece a la empresa de destino.', []];
            }
            if ($accion === 'trasladar' && BajaOperativa::jornadasAbiertas()->withoutGlobalScope('empresa')->where('trabajador_id', $persona->id)->exists()) {
                $mensaje = 'Hay jornadas sin salida.';
                $resolver = null;
                if (Gate::allows('historial.ver')) {
                    $resolver = BajaOperativa::urlResolver(['rut' => $persona->rut]);
                } else {
                    $mensaje .= ' Solicita su resolución a Administración.';
                }

                return [$mensaje, [], $resolver];
            }
            $consulta = $accion === 'baja'
                ? OperarPersonas::cambiosProgramados($persona)
                : OperarPersonas::cambiosIncompatibles($persona, $destino->id);
            $pendientes = $consulta->orderBy('id')->get(['id', 'fecha', 'turno_id'])->map(fn ($cambio) => [
                $cambio->id, $cambio->fecha->toDateString(), $cambio->turno_id,
            ])->all();
        }
        if ($accion === 'baja' && ! $persona->activo) {
            return ['La persona ya está inactiva.', $pendientes];
        }
        if ($accion === 'reactivar') {
            if ($persona->activo) {
                return ['La persona ya está activa.', []];
            }
            $retiro = $persona->periodosActividad()->latest('id')->firstOrFail()->fecha_retiro->toDateString();
            if ($datos['fecha_ingreso'] < $retiro) {
                return ['La fecha de reingreso es anterior a su último retiro.', []];
            }
        }
        if (in_array($accion, ['reactivar', 'turno_habitual', 'turno_fecha', 'trasladar'], true)
            && ! ($destino ?? $persona->empresa)->is_active) {
            return ['La empresa correspondiente está desactivada.', $pendientes];
        }
        if ($turno !== null && $turno->empresa_id !== ($destino?->id ?? $persona->empresa_id)) {
            return ['El turno elegido pertenece a otra empresa.', $pendientes];
        }
        if ($accion === 'turno_fecha') {
            if ($turno->id === $persona->turno_id) {
                return [OperarPersonas::YA_ES_HABITUAL, []];
            }
            if (! $persona->activo || ! $persona->periodosActividad()->incluye($datos['fecha'])->whereNull('fecha_retiro')->exists()) {
                return ['La fecha queda fuera del período vigente de la persona.', []];
            }
            if ($persona->jornadas()->withoutGlobalScope('empresa')->where('fecha', $datos['fecha'])->whereNotNull('ingreso_at')->exists()) {
                return ['Esa fecha ya tiene asistencia registrada.', []];
            }
            $anterior = $persona->cambiosTurno()->where('fecha', $datos['fecha'])->first();
            if ($anterior !== null) {
                $pendientes[] = [$anterior->id, $datos['fecha'], $anterior->turno_id];
            }
        }

        return [null, $pendientes];
    }
}
