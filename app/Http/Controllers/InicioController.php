<?php

namespace App\Http\Controllers;

use App\Asistencia\EjeTurnos;
use App\Asistencia\TableroTurnos;
use App\Asistencia\VentanaTurno;
use App\Models\Jornada;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

class InicioController extends Controller
{
    private const PENDIENTES_VISIBLES = 6;

    public function index(): View
    {
        $ahora = CarbonImmutable::now(VentanaTurno::ZONA);
        $tablero = new TableroTurnos($ahora);
        $pendientes = Jornada::with('trabajador')->porResolver($ahora)->orderByDesc('fecha')->orderByDesc('id');

        return view('inicio', [
            'ahora' => $ahora,
            'tablero' => $tablero,
            'eje' => EjeTurnos::para($tablero->turnos->flatMap(fn (object $f) => [
                EjeTurnos::hora($f->fecha, $f->horario->inicio),
                EjeTurnos::hora($f->fecha, $f->horario->extrasHasta ?? $f->horario->fin),
            ])),
            'totalPendientes' => (clone $pendientes)->count(),
            'pendientes' => $pendientes->limit(self::PENDIENTES_VISIBLES)->get(),
        ]);
    }

    public function cuenta(): View
    {
        return view('cuenta', ['usuarios' => auth()->user()->isAdmin() ? Usuario::orderBy('nombre')->get() : collect()]);
    }
}
