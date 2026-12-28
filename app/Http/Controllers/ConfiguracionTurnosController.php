<?php

namespace App\Http\Controllers;

use App\Asistencia\EjeTurnos;
use App\Asistencia\TurnoVigente;
use App\Models\CambioTurno;
use App\Models\Empresa;
use App\Models\Turno;
use App\Personas\BajaOperativa;
use App\Support\Actividad;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Pantalla de turnos y alta de empresas. Los turnos se editan en TurnoController. */
class ConfiguracionTurnosController extends Controller
{
    public function index(): View
    {
        $personas = auth()->user()->can('personas.ver');
        $empresas = Empresa::with(['turnos' => fn ($q) => $q
            ->when($personas, fn ($q) => $q->withCount(['trabajadores' => fn ($q) => $q->activos()]))
            ->orderByDesc('activo')->orderBy('hora_entrada')])
            ->orderBy('nombre')->get();
        [$activas, $inactivas] = $empresas->partition(fn (Empresa $e) => $e->is_active);

        // Fecha cualquiera, sin cambio de hora: aquí solo importa el horario de cada turno.
        $fecha = '2026-01-15';
        $eje = EjeTurnos::para($activas->flatMap->turnos->flatMap(function (Turno $turno) use ($fecha) {
            $h = $turno->horarioPara($fecha);

            return [EjeTurnos::hora($fecha, $h->inicio), EjeTurnos::hora($fecha, $h->extrasHasta ?? $h->fin)];
        }));

        return view('configuracion_turnos', compact('activas', 'inactivas', 'eje', 'fecha'));
    }

    public function crearEmpresa(Request $request): JsonResponse
    {
        $nombre = $this->nombreEmpresa($request);

        return DB::transaction(function () use ($nombre) {
            if ($existente = $this->empresaRepetida($nombre)) {
                return $this->respuestaRepetida($existente);
            }

            $empresa = Empresa::create(['nombre' => $nombre]);
            $empresa->turnos()->createMany([
                ['nombre' => 'Día', 'hora_entrada' => '07:00', 'hora_salida' => '16:00'],
                ['nombre' => 'Noche', 'hora_entrada' => '17:00', 'hora_salida' => '01:00', 'extras_hasta' => '03:00'],
            ]);
            Actividad::registrar('empresas.crear', $empresa, [], $empresa->id);

            return response()->json(['message' => 'Empresa creada con turnos Día y Noche.', 'empresa_id' => $empresa->id], 201);
        }, 3);
    }

    public function editarEmpresa(Request $request, Empresa $empresa): JsonResponse
    {
        $nombre = $this->nombreEmpresa($request);

        return DB::transaction(function () use ($empresa, $nombre) {
            if ($existente = $this->empresaRepetida($nombre, $empresa->id)) {
                return $this->respuestaRepetida($existente);
            }

            $empresa = Empresa::findOrFail($empresa->id);
            if ($empresa->nombre !== $nombre) {
                $anterior = $empresa->nombre;
                $empresa->update(['nombre' => $nombre]);
                Actividad::registrar('empresas.editar', $empresa, ['nombre_anterior' => $anterior, 'nombre' => $nombre], $empresa->id);
            }

            return response()->json(['message' => 'Nombre actualizado. Las consultas históricas mostrarán el nombre corregido.']);
        }, 3);
    }

    public function resumenBaja(Empresa $empresa): JsonResponse
    {
        $filtros = ['empresa_id' => $empresa->id];
        $cambios = $this->consultaCambiosFuturos($empresa)
            ->with(['trabajador:id,nombres,apellidos', 'turno:id,nombre'])->orderBy('fecha')->orderBy('id')->get();

        return response()->json([
            'personas_activas' => $empresa->trabajadores()->activos()->count(),
            'turnos_activos' => $empresa->turnos()->where('activo', true)->count(),
            'cambios_futuros' => $cambios->count(),
            'cambios' => $cambios->map(fn (CambioTurno $cambio) => [
                'fecha' => $cambio->fecha->format('d/m/Y'),
                'persona' => $cambio->trabajador->nombre_completo,
                'turno' => $cambio->turno->nombre,
            ]),
            'url_resolver' => BajaOperativa::jornadasAbiertas()->where($filtros)->exists()
                ? BajaOperativa::urlResolver($filtros)
                : null,
        ]);
    }

    public function desactivarEmpresa(Request $request, Empresa $empresa): JsonResponse
    {
        $datos = $request->validate(['confirmar_cambios' => 'sometimes|integer|min:0']);

        return DB::transaction(function () use ($empresa, $datos) {
            $empresa = Empresa::lockForUpdate()->findOrFail($empresa->id);
            if (! $empresa->is_active) {
                return response()->json(['message' => 'La empresa ya está desactivada.']);
            }
            $filtros = ['empresa_id' => $empresa->id];
            $bloqueo = BajaOperativa::comprobar(
                BajaOperativa::jornadasAbiertas()->where($filtros),
                $filtros,
                $this->consultaCambiosFuturos($empresa)->count(),
                $datos['confirmar_cambios'] ?? 0,
            );
            if ($bloqueo !== null) {
                return $bloqueo;
            }

            $empresa->forceFill(['is_active' => false])->save();
            Actividad::registrar('empresas.desactivar', $empresa, [], $empresa->id);

            return response()->json(['message' => "{$empresa->nombre} quedó desactivada. Sus trabajadores no podrán marcar."]);
        });
    }

    public function reactivarEmpresa(Empresa $empresa): JsonResponse
    {
        return DB::transaction(function () use ($empresa) {
            $empresa = Empresa::lockForUpdate()->findOrFail($empresa->id);
            if (! $empresa->is_active) {
                $empresa->forceFill(['is_active' => true])->save();
                Actividad::registrar('empresas.reactivar', $empresa, [], $empresa->id);
            }

            return response()->json(['message' => "{$empresa->nombre} quedó activa."]);
        });
    }

    private function consultaCambiosFuturos(Empresa $empresa): Builder
    {
        return CambioTurno::where('fecha', '>=', TurnoVigente::hoy())
            ->whereHas('trabajador', fn ($q) => $q->where('empresa_id', $empresa->id)->activos())
            ->whereHas('turno', fn ($q) => $q->where('empresa_id', $empresa->id));
    }

    private function nombreEmpresa(Request $request): string
    {
        return Str::squish($request->validate(['nombre_empresa' => 'required|string|max:255'])['nombre_empresa']);
    }

    private function empresaRepetida(string $nombre, ?int $excluir = null): ?Empresa
    {
        $normalizado = Str::lower($nombre);
        $empresas = Empresa::orderBy('id')->lockForUpdate()->get(['id', 'nombre', 'is_active']);

        return $empresas->first(fn (Empresa $empresa) => $empresa->id !== $excluir && Str::lower(Str::squish($empresa->nombre)) === $normalizado)
            ?? Empresa::where('nombre', $nombre)->when($excluir !== null, fn ($q) => $q->whereKeyNot($excluir))->first();
    }

    private function respuestaRepetida(Empresa $empresa): JsonResponse
    {
        return response()->json([
            'message' => $empresa->is_active
                ? 'Ya existe una empresa activa con ese nombre.'
                : 'Esa empresa ya existe, pero está desactivada. Puedes reactivarla más abajo.',
        ], 422);
    }
}
