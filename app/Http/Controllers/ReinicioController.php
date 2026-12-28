<?php

namespace App\Http\Controllers;

use App\Support\Actividad;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class ReinicioController extends Controller
{
    private const SESION = 'reinicio_operacion';

    private const OPCIONES = [
        'asistencias' => 'Solo asistencias',
        'personas' => 'Asistencias y trabajadores',
        'operacion' => 'Toda la operación',
    ];

    // Primero las tablas dependientes. DELETE conserva los identificadores y permite revertir la transacción.
    private static function tablas(string $alcance): array
    {
        $tablas = ['correcciones' => 'Correcciones', 'marcas' => 'Marcas', 'jornadas' => 'Jornadas'];
        if (in_array($alcance, ['personas', 'operacion'], true)) {
            $tablas += ['cambios_turno' => 'Cambios de turno', 'periodos_actividad' => 'Períodos de actividad',
                'trabajadores' => 'Trabajadores activos e inactivos'];
        }
        if ($alcance === 'operacion') {
            $tablas += ['temporadas' => 'Temporadas', 'empresa_usuario' => 'Asignaciones de cuentas a empresas',
                'turnos' => 'Turnos', 'empresas' => 'Empresas'];
        }

        return $tablas;
    }

    public function revisar(Request $request): View
    {
        $alcance = $request->query('alcance');
        abort_unless(is_string($alcance) && isset(self::OPCIONES[$alcance]), 404);
        $tablas = self::tablas($alcance);
        $cantidades = [];
        foreach ($tablas as $tabla => $titulo) {
            $cantidades[$tabla] = DB::table($tabla)->count();
        }
        $token = Str::random(48);
        $request->session()->put(self::SESION, [
            'actor' => $request->user()->getAuthIdentifier(),
            'vence' => now()->addMinutes(10)->timestamp,
            'alcance' => $alcance,
            'cantidades' => $cantidades,
            'token' => $token,
        ]);

        return view('reinicio', [
            'titulo' => self::OPCIONES[$alcance],
            'alcance' => $alcance,
            'tablas' => $tablas,
            'cantidades' => $cantidades,
            'token' => $token,
        ]);
    }

    public function borrar(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'revision' => ['required', 'string', 'size:48'],
            'confirmacion' => ['required', 'string', 'in:BORRAR'],
            'current_password' => ['required', 'string', 'current_password'],
        ], [
            'revision.*' => 'Vuelve a revisar los datos antes de borrarlos.',
            'confirmacion.*' => 'Escribe BORRAR para confirmar.',
            'current_password.*' => 'Revisa tu contraseña actual.',
        ]);
        $plan = $request->session()->get(self::SESION);
        if (! $plan || $plan['actor'] !== $request->user()->getAuthIdentifier()
            || $plan['vence'] <= now()->timestamp || ! hash_equals($plan['token'], $datos['revision'])) {
            return to_route('ajustes')->withErrors(['revision' => 'La revisión venció o cambió. Vuelve a elegir qué borrar.']);
        }

        DB::transaction(function () use ($plan) {
            foreach (self::tablas($plan['alcance']) as $tabla => $titulo) {
                if (DB::table($tabla)->delete() !== $plan['cantidades'][$tabla]) {
                    throw ValidationException::withMessages(['revision' => 'Las cantidades cambiaron. No se borró nada. Revisa el resumen actualizado.']);
                }
            }
            Actividad::registrar('Reinicio de operación', null, ['alcance' => $plan['alcance']] + $plan['cantidades']);
        }, 3);

        $request->session()->forget(self::SESION);

        return to_route('ajustes')->with('aviso', 'Se completó el borrado. Opción elegida: '.self::OPCIONES[$plan['alcance']].'.');
    }
}
