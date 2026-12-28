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
                'clave_zip' => ['nullable', 'string', 'min:12', 'max:128', 'different:current_password'],
            ], [
                'correo.required_if' => 'Ingresa el correo de confianza para activar el envío.',
                'correo.email' => 'Escribe una sola dirección válida.',
                'clave_zip.min' => 'La clave del ZIP debe tener al menos 12 caracteres.',
                'clave_zip.different' => 'Elige una clave distinta a tu contraseña de acceso.',
            ]);
            $config->activo = $request->boolean('activo');
            $config->correo = $datos['correo'] ?? null;
            $config->hora = $datos['hora'];
            if ($request->filled('clave_zip')) {
                $config->clave_zip = $datos['clave_zip'];
            }
            if ($config->activo && ! $config->clave_zip) {
                throw ValidationException::withMessages(['clave_zip' => 'Define una clave para proteger el Excel.']);
            }
            $config->limpiarError();
            $config->save();
            Actividad::registrar('asistencia.configurar_correo', $config, ['activo' => $config->activo, 'hora' => $config->hora]);

            return $config->activo ? 'Envío diario activado.' : 'Envío pausado. Se conservarán los cambios pendientes.';
        }));

        return $resultado ? back()->with('estado', $resultado) : back()->withErrors(['correo' => 'Envío en curso. Vuelve a intentar en unos minutos.']);
    }
}
