<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Support\Actividad;
use App\Support\AdministracionAccesos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function showLoginForm(): View
    {
        return view('Auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credenciales = $request->validate([
            'usuario' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ]);

        $usuario = Usuario::find($credenciales['usuario']);
        if ($usuario && $usuario->activo && Hash::check($credenciales['password'], $usuario->password)) {
            $usuario->ultimo_ingreso_at = now();
            $usuario->save();
            Auth::setRememberDuration(10080);
            Auth::login($usuario, $request->boolean('remember'));

            return redirect()->intended(route('inicio'));
        }

        return back()->withErrors([
            'usuario' => 'Las credenciales proporcionadas no coinciden con nuestros registros.',
        ])->onlyInput('usuario');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function changePassword(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'current_password' => ['required', 'string', 'current_password:web'],
            'new_password' => AdministracionAccesos::claveNueva(),
            'target_usuario' => ['prohibited'],
        ], [
            'current_password.current_password' => 'La contraseña actual es incorrecta.',
            'new_password.confirmed' => 'Las contraseñas no coinciden.',
            'new_password.min' => 'La contraseña debe tener al menos 8 caracteres.',
        ]);

        DB::transaction(function () use ($request, $datos): void {
            $cuenta = $request->user();
            $cuenta->password = $datos['new_password'];
            $cuenta->save();
            Actividad::registrar('usuario.cambiar_clave', $cuenta);
        });

        return redirect()->route('cuenta')->with('estado', 'Contraseña actualizada.');
    }
}
