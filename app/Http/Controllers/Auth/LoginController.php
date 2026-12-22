<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use App\Models\Usuario;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class LoginController extends Controller
{
    public function showLoginForm(): View
    {
        return view('Auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credenciales = $request->validate([
            'usuario' => 'required|string',
            'password' => 'required|string',
            'remember' => 'nullable|boolean'  // ✅ Validar el campo remember
        ]);

        $usuario = Usuario::where('usuario', $credenciales['usuario'])->first();

        if ($usuario && Hash::check($credenciales['password'], $usuario->password)) {
            
            // ✅ Verificar si el usuario marcó "Recordarme"
            $remember = $request->boolean('remember');
            
            // ✅ Si marcó "Recordarme", configurar duración de 7 días
            if ($remember) {
                Auth::setRememberDuration(10080); // 10,080 minutos = 7 días
            }
            
            // Iniciar sesión con el valor de remember
            Auth::login($usuario, $remember);
            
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

    public function changePassword(Request $request)
    {
        $currentUser = Auth::user();
        $targetUsername = $request->input('target_usuario');

        // ✅ CORREGIDO: Determinar si se necesita contraseña actual
        $isChangingOwnPassword = empty($targetUsername) || $targetUsername === $currentUser->usuario;

        // ✅ Validación dinámica según el caso
        $rules = [
            'new_password' => ['required', 'string', 'confirmed', Password::min(8)],
            'target_usuario' => 'nullable|string|exists:usuarios,usuario',
        ];

        // Solo requerir contraseña actual si está cambiando su propia contraseña
        if ($isChangingOwnPassword) {
            $rules['current_password'] = 'required|string';
        }

        $request->validate($rules);

        // Si es admin y seleccionó un usuario diferente al suyo
        if ($currentUser->isAdmin() && !$isChangingOwnPassword) {
            // Cambiar contraseña de otro usuario (solo admin)
            $targetUser = Usuario::where('usuario', $targetUsername)->firstOrFail();
            
            $targetUser->password = Hash::make($request->new_password);
            $targetUser->save();

            return response()->json([
                'success' => true, 
                'message' => "¡Contraseña de {$targetUser->nombre} actualizada con éxito!"
            ]);
        }

        // Cambiar su propia contraseña (requiere verificación)
        if (!Hash::check($request->current_password, $currentUser->password)) {
            return response()->json([
                'success' => false, 
                'message' => 'La contraseña actual es incorrecta.'
            ], 422);
        }

        $currentUser->password = Hash::make($request->new_password);
        $currentUser->save();

        return response()->json([
            'success' => true, 
            'message' => '¡Contraseña actualizada con éxito!'
        ]);
    }
}
