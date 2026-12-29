<?php

namespace App\Http\Controllers;

use App\Models\Jornada;
use App\Models\ScheduledReportConfig;
use App\Support\Actividad;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReporteCorreoController extends Controller
{
    public function index(): View
    {
        return view('correo-asistencia', [
            'config' => ScheduledReportConfig::actual(),
            'pendientes' => Jornada::whereNotNull('reporte_pendiente')->count(),
        ]);
    }

    public function guardar(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'string', 'current_password']], [
            'current_password.current_password' => 'La contraseña actual es incorrecta.',
        ]);

        $resultado = Cache::lock('correo-asistencia', 900)->get(fn () => DB::transaction(function () use ($request) {
            $config = ScheduledReportConfig::actual();
            if ($config->en_proceso) {
                $request->validate(['resolver' => 'required|in:recibido,reintentar', 'inicio' => 'required|string']);
                if ($request->inicio !== $config->en_proceso['inicio']) {
                    throw ValidationException::withMessages(['inicio' => 'Actualiza la página antes de confirmar.']);
                }
                if ($request->resolver === 'recibido') {
                    $config->confirmar();
                } else {
                    $config->en_proceso = null;
                    $config->limpiarError();
                    $config->save();
                }
                Actividad::registrar('asistencia.'.$request->resolver, $config);

                return 'Se actualizó el estado del reporte.';
            }

            $datos = $request->validate([
                'correo' => ['nullable', 'required_if:activo,1', 'string', 'email:rfc', 'max:254'],
                'hora' => ['required', 'date_format:H:i'],
                'activo' => ['required', 'in:0,1'],
            ], [
                'correo.required_if' => 'Ingresa el correo de confianza para activar el envío.',
                'correo.email' => 'Escribe una sola dirección válida.',
            ]);
            $config->activo = $request->boolean('activo');
            $config->correo = $datos['correo'] ?? null;
            $config->hora = $datos['hora'];
            $config->limpiarError();
            $config->save();
            Actividad::registrar('asistencia.configurar_correo', $config, ['activo' => $config->activo, 'hora' => $config->hora]);

            return $config->activo ? 'Envío diario activado.' : 'Envío pausado. Se conservarán los cambios pendientes.';
        }));

        return $resultado ? back()->with('estado', $resultado) : back()->withErrors(['correo' => 'Envío en curso. Vuelve a intentar en unos minutos.']);
    }

    /**
     * Usa como destino el correo de recuperación ya confirmado de quien administra.
     * No pide la contraseña: se exigió al registrar ese correo y aquí no se puede elegir otro.
     */
    public function usarRecuperacion(Request $request): RedirectResponse
    {
        $cuenta = $request->user();
        if (! $cuenta->email || ! $cuenta->email_verified_at) {
            return redirect()->route('cuenta')->withErrors(['correo' => 'Primero confirma tu correo de recuperación.']);
        }

        $guardado = Cache::lock('correo-asistencia', 900)->get(fn () => DB::transaction(function () use ($cuenta) {
            $config = ScheduledReportConfig::actual();
            if ($config->en_proceso) {
                return false;
            }
            $config->correo = $cuenta->email;
            $config->limpiarError();
            $config->save();
            Actividad::registrar('asistencia.configurar_correo', $config, ['activo' => $config->activo, 'hora' => $config->hora]);

            return true;
        }));

        return $guardado
            ? redirect()->route('cuenta')->with('estado', 'Los envíos de asistencia llegarán a '.$cuenta->email.'.')
            : redirect()->route('cuenta')->withErrors(['correo' => 'Hay un envío en curso o sin confirmar. Revísalo en Correo de asistencia antes de cambiar el destino.']);
    }
}
