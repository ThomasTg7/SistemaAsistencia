<?php

namespace App\Http\Controllers;

use App\Asistencia\TurnoVigente;
use App\Asistencia\VentanaTurno;
use App\Models\Empresa;
use App\Models\Trabajador;
use App\Models\Turno;
use App\Support\Actividad;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TurnoController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $empresaId = $request->validate(['empresa_id' => 'required|integer'])['empresa_id'];
        $turno = DB::transaction(function () use ($request, $empresaId) {
            Empresa::lockForUpdate()->findOrFail($empresaId);
            $turno = Turno::create(['empresa_id' => $empresaId] + $this->validar($request, $empresaId));
            Actividad::registrar('Turno creado', $turno);

            return $turno;
        });

        return response()->json(['message' => 'Turno creado.', 'turno_id' => $turno->id], 201);
    }

    public function update(Request $request, Turno $turno): JsonResponse
    {
        DB::transaction(function () use ($turno, $request) {
            $turno->update($this->validar($request, $turno->empresa_id, $turno));
            Actividad::registrar('Turno editado', $turno, ['campos' => array_keys($turno->getChanges())]);
        });

        return response()->json(['message' => 'Turno guardado. Las jornadas ya iniciadas conservan su horario.']);
    }

    /** Activa o desactiva. Un turno nunca se borra, porque sus jornadas lo necesitan. */
    public function estado(Turno $turno): JsonResponse
    {
        return DB::transaction(function () use ($turno) {
            Empresa::lockForUpdate()->findOrFail($turno->empresa_id);
            $turno = Turno::lockForUpdate()->findOrFail($turno->id);
            $asignados = $turno->activo
                ? Trabajador::where('turno_id', $turno->id)
                    ->orWhereHas('cambiosTurno', fn ($c) => $c->where('turno_id', $turno->id)->where('fecha', '>=', TurnoVigente::hoy()))
                    ->count()
                : 0;
            if ($asignados > 0) {
                $quienes = $asignados === 1 ? '1 trabajador' : "$asignados trabajadores";

                return response()->json(['message' => "Reasigna $quienes antes de desactivar este turno."], 422);
            }

            $turno->update(['activo' => ! $turno->activo]);

            Actividad::registrar($turno->activo ? 'Turno activado' : 'Turno desactivado', $turno);

            return response()->json(['message' => $turno->activo ? 'Turno activado.' : 'Turno desactivado.']);
        }, 3);
    }

    public function copiar(Request $request, Empresa $empresa): JsonResponse
    {
        $origen = $request->validate([
            'origen_id' => ['required', 'integer', Rule::notIn([$empresa->id])],
        ])['origen_id'];

        Empresa::findOrFail($origen);
        [$copiados, $omitidos] = DB::transaction(function () use ($origen, $empresa) {
            $existentes = $empresa->turnos()->pluck('nombre')->map(fn ($n) => mb_strtolower($n));
            [$repetidos, $nuevos] = Turno::where('empresa_id', $origen)->where('activo', true)->orderBy('id')->get()
                ->partition(fn (Turno $t) => $existentes->contains(mb_strtolower($t->nombre)));
            $nuevos->each(fn (Turno $t) => $t->replicate()->fill(['empresa_id' => $empresa->id])->save());

            Actividad::registrar('Turnos copiados', $empresa, ['origen' => $origen, 'cantidad' => $nuevos->count()]);

            return [$nuevos->count(), $repetidos->count()];
        });

        $mensaje = $copiados === 1 ? 'Se copió 1 turno.' : "Se copiaron $copiados turnos.";
        if ($omitidos > 0) {
            $mensaje .= $omitidos === 1 ? ' Se omitió 1 que ya existía.' : " Se omitieron $omitidos que ya existían.";
        }

        return response()->json(['message' => $mensaje]);
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, int $empresaId, ?Turno $turno = null): array
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:60', Rule::unique('turnos')->where('empresa_id', $empresaId)->ignore($turno)],
            'hora_entrada' => 'required|date_format:H:i',
            'hora_salida' => 'required|date_format:H:i',
            'extras_hasta' => 'nullable|date_format:H:i',
            'tolerancia_min' => 'sometimes|required|integer|between:0,240',
            'margen_extra_min' => 'sometimes|required|integer|between:0,59',
        ], ['nombre.unique' => 'Ya existe un turno con ese nombre en la empresa.']);

        $datos['extras_hasta'] ??= null;
        $tolerancia = $datos['tolerancia_min'] ?? $turno?->tolerancia_min ?? 30;

        if ($errores = VentanaTurno::validar($datos['hora_entrada'], $datos['hora_salida'], $datos['extras_hasta'], $tolerancia)) {
            throw ValidationException::withMessages(['hora_salida' => $errores]);
        }

        return $datos;
    }
}
