<?php

namespace App\Http\Controllers;

use App\Asistencia\EjeTurnos;
use App\Asistencia\TableroTurnos;
use App\Asistencia\VentanaTurno;
use App\Models\Jornada;
use App\Respaldos\GestionRespaldos;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

class InicioController extends Controller
{
    private const PENDIENTES_VISIBLES = 6;

    public function index(GestionRespaldos $respaldos): View
    {
        $ahora = CarbonImmutable::now(VentanaTurno::ZONA);
        $tablero = auth()->user()->can('asistencia.faltantes') ? new TableroTurnos($ahora) : null;
        $pendientes = auth()->user()->can('historial.ver')
            ? Jornada::with('trabajador')->porResolver($ahora)->orderByDesc('fecha')->orderByDesc('id') : null;

        return view('inicio', [
            'alertaRespaldo' => auth()->user()->can('administrar') && $respaldos->estado()['alertas'] !== [],
            'ahora' => $ahora,
            'tablero' => $tablero,
            'eje' => EjeTurnos::para(($tablero?->turnos ?? collect())->flatMap(fn (object $f) => [
                EjeTurnos::hora($f->fecha, $f->horario->inicio),
                EjeTurnos::hora($f->fecha, $f->horario->extrasHasta ?? $f->horario->fin),
            ])),
            'totalPendientes' => $pendientes ? (clone $pendientes)->count() : 0,
            'pendientes' => $pendientes?->limit(self::PENDIENTES_VISIBLES)->get() ?? collect(),
        ]);
    }
}
