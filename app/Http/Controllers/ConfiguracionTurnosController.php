<?php

namespace App\Http\Controllers;

use App\Asistencia\EjeTurnos;
use App\Models\Empresa;
use App\Models\Turno;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Pantalla de turnos y alta de empresas. Los turnos se editan en TurnoController. */
class ConfiguracionTurnosController extends Controller
{
    public function index(): View
    {
        $empresas = Empresa::with(['turnos' => fn ($q) => $q->withCount('trabajadores')->orderByDesc('activo')->orderBy('hora_entrada')])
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
        $nombre = trim($request->validate(['nombre_empresa' => 'required|string|max:255'])['nombre_empresa']);

        if ($existente = Empresa::where('nombre', $nombre)->first()) {
            return response()->json([
                'message' => $existente->is_active
                    ? 'Ya existe una empresa activa con ese nombre.'
                    : 'Esa empresa ya existe, pero está desactivada. Puedes reactivarla más abajo.',
            ], 422);
        }

        $empresa = DB::transaction(function () use ($nombre) {
            $empresa = Empresa::create(['nombre' => $nombre]);
            $empresa->turnos()->createMany([
                ['nombre' => 'Día', 'hora_entrada' => '07:00', 'hora_salida' => '16:00'],
                ['nombre' => 'Noche', 'hora_entrada' => '17:00', 'hora_salida' => '01:00', 'extras_hasta' => '03:00'],
            ]);

            return $empresa;
        });

        return response()->json(['message' => 'Empresa creada con turnos Día y Noche.', 'empresa_id' => $empresa->id], 201);
    }

    public function desactivarEmpresa(Empresa $empresa): JsonResponse
    {
        $empresa->forceFill(['is_active' => false])->save();

        return response()->json(['message' => "{$empresa->nombre} quedó desactivada. Sus trabajadores no podrán marcar."]);
    }

    public function reactivarEmpresa(Empresa $empresa): JsonResponse
    {
        $empresa->forceFill(['is_active' => true])->save();

        return response()->json(['message' => "{$empresa->nombre} quedó activa."]);
    }
}
