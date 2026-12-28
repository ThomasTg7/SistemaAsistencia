<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Notifications\RecuperarClave;
use App\Support\AccesoCuenta;
use App\Support\Actividad;
use App\Support\AdministracionAccesos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class RecuperacionController extends Controller
{
    public function solicitar(): Response
    {
        return $this->formulario('Auth.solicitar-clave');
    }

    public function enviar(Request $request): RedirectResponse
    {
        abort_unless(AccesoCuenta::recuperacionDisponible(), 404);
        $datos = $request->validate(['email' => ['required', 'email', 'max:254']]);
        $email = Str::lower($datos['email']);

        try {
            DB::transaction(function () use ($email): void {
                $cuenta = Usuario::where('email', $email)->where('activo', true)
                    ->whereNotNull('email_verified_at')->lockForUpdate()->first();

                Password::broker()->sendResetLink([
                    'email' => $email,
                    'activo' => true,
                    fn ($query) => $query->whereNotNull('email_verified_at'),
                ], function (Usuario $destinatario, string $token) use ($cuenta): void {
                    if ($cuenta?->is($destinatario)) {
                        $destinatario->notify(new RecuperarClave($token));
                    }
                });
            }, attempts: 3);
        } catch (TransportExceptionInterface) {
            logger()->warning('No se pudo enviar un enlace de recuperación.');
        }

        return back()->with('estado', 'Si el correo corresponde a una cuenta activa y verificada, recibirás un enlace.');
    }

    public function cambiar(Request $request, string $token): Response
    {
        return $this->formulario('Auth.restablecer-clave', [
            'token' => $token,
            'email' => $request->string('email')->value(),
        ]);
    }

    public function guardar(Request $request): RedirectResponse
    {
        abort_unless(AccesoCuenta::recuperacionDisponible(), 404);
        $datos = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'token' => ['required', 'string', 'max:128'],
            'password' => AdministracionAccesos::claveNueva(),
        ], AdministracionAccesos::mensajes());

        $resultado = DB::transaction(function () use ($datos): string {
            $email = Str::lower($datos['email']);
            $cuenta = Usuario::where('email', $email)->where('activo', true)
                ->whereNotNull('email_verified_at')->lockForUpdate()->first();
            if (! $cuenta) {
                return Password::INVALID_TOKEN;
            }

            return Password::broker()->reset([
                'email' => $email,
                'activo' => true,
                'email_verified_at' => $cuenta->getRawOriginal('email_verified_at'),
                'password' => $datos['password'],
                'token' => $datos['token'],
            ], function (Usuario $cuenta, #[\SensitiveParameter] string $clave): void {
                AccesoCuenta::cambiarClave($cuenta, $clave);
                Actividad::registrar('usuario.recuperar_clave', $cuenta);
            });
        }, attempts: 3);

        if ($resultado === Password::PASSWORD_RESET) {
            return redirect()->route('login')->with('estado', 'Contraseña actualizada. Ingresa con tu nueva contraseña.');
        }

        return redirect()->route('password.request')->withErrors([
            'email' => 'El enlace venció, ya se usó o dejó de ser válido. Solicita uno nuevo.',
        ]);
    }

    private function formulario(string $vista, array $datos = []): Response
    {
        abort_unless(AccesoCuenta::recuperacionDisponible(), 404);

        return response()->view($vista, $datos)
            ->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
