<?php

namespace App\Personas;

use App\Asistencia\FaltantesTurno;
use App\Asistencia\TableroTurnos;
use App\Asistencia\TipoMarca;
use App\Asistencia\TurnoVigente;
use App\Asistencia\VentanaTurno;
use App\Models\Trabajador;
use App\Models\Turno;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class ConsultaPersonas
{
    public static function filtrar(array $entrada, bool $mostrarEstados = true): array
    {
        $datos = Validator::make($entrada, [
            'buscar_rut' => 'nullable|string|max:255',
            'empresa_id' => 'nullable|integer',
            'turno_id' => 'nullable|integer',
            'fecha' => 'nullable|date_format:Y-m-d',
            'estado' => ['nullable', Rule::in(['adentro', 'falta', 'salio'])],
            'activo' => ['nullable', Rule::in(['activos', 'inactivos', 'todos'])],
        ])->validate();

        $consulta = Trabajador::select(Trabajador::CAMPOS_OPERATIVOS);
        $activo = $datos['activo'] ?? 'activos';
        if ($activo !== 'todos') {
            $consulta->where('activo', $activo === 'activos');
        }
        if (isset($datos['empresa_id'])) {
            $consulta->where('empresa_id', $datos['empresa_id']);
        }

        $turno = isset($datos['turno_id']) ? Turno::findOrFail($datos['turno_id']) : null;
        $estado = $datos['estado'] ?? '';
        $estados = [];
        if (auth()->user()->can('asistencia.faltantes')) {
            $ahora = CarbonImmutable::now(VentanaTurno::ZONA);
            if ($turno && $estado === 'falta') {
                $fecha = $datos['fecha'] ?? TurnoVigente::fecha($turno, $ahora);
                $faltan = FaltantesTurno::consultar($turno, $fecha, TipoMarca::Ingreso)['trabajadores'];
                $texto = $ahora >= $turno->horarioPara($fecha)->inicio ? 'Sin ingreso' : 'Por llegar';
                $estados = $faltan->mapWithKeys(fn (Trabajador $persona) => [$persona->id => ['falta', $texto]])->all();
            } elseif ($mostrarEstados || $estado !== '') {
                $estados = (new TableroTurnos($ahora))->personas();
            }
        } elseif ($estado !== '' || isset($datos['fecha'])) {
            abort(403);
        }
        if ($turno !== null && $estado !== 'falta') {
            $consulta->where('turno_id', $turno->id);
        }
        if ($estado !== '') {
            $consulta->whereKey(array_keys(array_filter($estados, fn (array $fila) => $fila[0] === $estado)));
        }
        if (isset($datos['buscar_rut'])) {
            $consulta->buscar($datos['buscar_rut']);
        }

        return [$consulta, $estados, [
            'buscar_rut' => $datos['buscar_rut'] ?? '',
            'empresa_id' => $datos['empresa_id'] ?? null,
            'turno_id' => $turno?->id,
            'fecha' => $datos['fecha'] ?? null,
            'activo' => $activo,
            'estado' => $estado,
        ]];
    }
}
