<?php

namespace App\Http\Controllers\Accesos;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Notifications\ConfirmarCorreo;
use App\Support\AccesoCuenta;
use App\Support\Actividad;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class CorreoController extends Controller
{
    public function solicitar(Request $request): RedirectResponse
    {
        abort_unless(AccesoCuenta::recuperacionDisponible(), 404);
        $datos = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'current_password' => ['required', 'string', 'max:4096'],
        ]);
        $email = Str::lower($datos['email']);
        $token = Str::random(64);

        $cuenta = DB::transaction(function () use ($request, $email, $datos, $token): Usuario {
            $cuenta = $this->bloquearCuenta($request);
            if (! Hash::check($datos['current_password'], $cuenta->password)) {
                throw ValidationException::withMessages(['current_password' => 'La contraseña actual es incorrecta.']);
            }
            $this->comprobarCorreoDisponible($email, $cuenta);

            $cuenta->email_pendiente = $email;
            $cuenta->email_pendiente_token = hash('sha256', $token);
            $cuenta->save();
            Actividad::registrar('usuario.solicitar_cambio_correo', $cuenta);

            return $cuenta;
        }, attempts: 3);

        $vence = now()->addHour();
        $url = URL::temporarySignedRoute('correo.confirmar', $vence, ['cuenta' => $cuenta->usuario, 'token' => $token]);
        try {
            Notification::route('mail', $email)->notify(new ConfirmarCorreo($url, $vence));
        } catch (TransportExceptionInterface) {
            logger()->warning('No se pudo enviar un enlace de confirmación de correo.');

            return back()->withErrors(['email' => 'No se pudo enviar la confirmación. Puedes volver a solicitarla.']);
        }

        return back()->with('estado', 'Revisa tu nuevo correo y abre el enlace para confirmar el cambio.');
    }

    public function confirmar(Request $request): RedirectResponse
    {
        abort_unless(AccesoCuenta::recuperacionDisponible(), 404);
        abort_unless($request->string('cuenta')->value() === $request->user()->usuario, 403);

        try {
            DB::transaction(function () use ($request): void {
                $cuenta = $this->bloquearCuenta($request);
                $token = $request->string('token')->value();
                abort_unless($cuenta->email_pendiente && hash_equals($cuenta->email_pendiente_token ?? '', hash('sha256', $token)), 403);
                $this->comprobarCorreoDisponible($cuenta->email_pendiente, $cuenta);

                if ($cuenta->email) {
                    Password::broker()->deleteToken($cuenta);
                }
                $cuenta->email = $cuenta->email_pendiente;
                $cuenta->email_verified_at = now();
                $cuenta->email_pendiente = null;
                $cuenta->email_pendiente_token = null;
                $cuenta->save();
                Actividad::registrar('usuario.confirmar_correo', $cuenta);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Ese correo ya está registrado en otra cuenta.']);
        }

        return redirect()->route('cuenta')->with('estado', 'Correo de recuperación confirmado.')->with('ofrecer_correo_envio', true);
    }

    public function quitar(Request $request): RedirectResponse
    {
        abort_unless(AccesoCuenta::recuperacionDisponible(), 404);
        $datos = $request->validateWithBag('quitarCorreo', ['current_password' => ['required', 'string', 'max:4096']]);

        DB::transaction(function () use ($request, $datos): void {
            $cuenta = $this->bloquearCuenta($request);
            if (! Hash::check($datos['current_password'], $cuenta->password)) {
                throw ValidationException::withMessages(['current_password' => 'La contraseña actual es incorrecta.'])
                    ->errorBag('quitarCorreo');
            }
            if ($cuenta->email === null) {
                return;
            }

            // Los enlaces ya enviados, de recuperación o de confirmación, dejan de servir.
            Password::broker()->deleteToken($cuenta);
            $cuenta->email = null;
            $cuenta->email_verified_at = null;
            $cuenta->email_pendiente = null;
            $cuenta->email_pendiente_token = null;
            $cuenta->save();
            Actividad::registrar('usuario.quitar_correo', $cuenta);
        }, attempts: 3);

        return redirect()->route('cuenta')->with('estado', 'Correo de recuperación quitado.');
    }

    private function bloquearCuenta(Request $request): Usuario
    {
        $cuenta = Usuario::whereKey($request->user()->usuario)->lockForUpdate()->firstOrFail();
        abort_unless($cuenta->activo && $cuenta->version_sesion === $request->session()->get(AccesoCuenta::VERSION), 403);

        return $cuenta;
    }

    private function comprobarCorreoDisponible(string $email, Usuario $cuenta): void
    {
        if ($cuenta->email === $email) {
            throw ValidationException::withMessages(['email' => 'Este ya es tu correo de recuperación.']);
        }
        if (Usuario::where('email', $email)->whereKeyNot($cuenta->usuario)->exists()) {
            throw ValidationException::withMessages(['email' => 'Ese correo ya está registrado en otra cuenta.']);
        }
    }
}
