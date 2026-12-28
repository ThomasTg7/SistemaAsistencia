<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Ajustes;
use App\Models\Usuario;
use App\Support\AccesoCuenta;
use App\Support\Actividad;
use App\Support\AdministracionAccesos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function showLoginForm(): View
    {
        return view('Auth.login');
    }

    public function login(Request $request, Timebox $timebox): RedirectResponse
    {
        $credenciales = $request->validate([
            'usuario' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:4096'],
            'remember' => ['nullable', 'boolean'],
        ]);

        $recordar = Ajustes::actual()->recordarme && $request->boolean('remember');
        $cuenta = $timebox->call(function (Timebox $timebox) use ($credenciales, $recordar) {
            $cuenta = DB::transaction(function () use ($credenciales, $recordar) {
                $cuenta = Usuario::whereKey($credenciales['usuario'])->lockForUpdate()->first();
                if (! $cuenta?->activo || ! Hash::check($credenciales['password'], $cuenta->password)) {
                    return null;
                }
                if ($cuenta->requiere_cambio_clave) {
                    if ($cuenta->clave_temporal_usada_at || ! $cuenta->clave_temporal_vence_at?->isFuture()) {
                        return null;
                    }
                    $cuenta->clave_temporal_usada_at = now();
                } elseif ($recordar && ! $cuenta->getRememberToken()) {
                    $cuenta->setRememberToken(Str::random(60));
                }
                $cuenta->ultimo_ingreso_at = now();
                $cuenta->save();

                return $cuenta;
            }, attempts: 3);
            if ($cuenta) {
                $timebox->returnEarly();
            }

            return $cuenta;
        }, 200000);

        if ($cuenta) {
            AccesoCuenta::iniciar($request, $cuenta, $recordar && ! $cuenta->requiere_cambio_clave);

            return $cuenta->requiere_cambio_clave
                ? redirect()->route('cuenta')
                : redirect()->intended(route('inicio'));
        }

        return back()->withErrors([
            'usuario' => 'Las credenciales proporcionadas no coinciden con nuestros registros.',
        ])->onlyInput('usuario');
    }

    public function logout(Request $request): RedirectResponse
    {
        AccesoCuenta::cerrar($request, revocarRecordatorio: true);

        return redirect()->route('login');
    }

    public function changePassword(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'current_password' => ['required', 'string', 'max:4096'],
            'new_password' => AdministracionAccesos::claveNueva(),
            'target_usuario' => ['prohibited'],
        ], [
            'new_password.confirmed' => 'Las contraseñas no coinciden.',
            'new_password.min' => 'La contraseña debe tener al menos 8 caracteres.',
        ]);

        $cuenta = DB::transaction(function () use ($request, $datos): Usuario {
            $cuenta = Usuario::whereKey($request->user()->usuario)->lockForUpdate()->firstOrFail();
            abort_unless($cuenta->activo && $cuenta->version_sesion === $request->session()->get(AccesoCuenta::VERSION), 403);
            if (! Hash::check($datos['current_password'], $cuenta->password)) {
                throw ValidationException::withMessages(['current_password' => 'La contraseña actual es incorrecta.']);
            }
            if (Hash::check($datos['new_password'], $cuenta->password)) {
                throw ValidationException::withMessages(['new_password' => 'Elige una contraseña distinta de la actual.']);
            }

            AccesoCuenta::cambiarClave($cuenta, $datos['new_password']);
            Actividad::registrar('usuario.cambiar_clave', $cuenta);

            return $cuenta;
        }, attempts: 3);

        AccesoCuenta::cerrar($request);
        AccesoCuenta::iniciar($request, $cuenta, false);

        return redirect()->route('cuenta')->with('estado', 'Contraseña actualizada.');
    }
}
