<?php

namespace App\Support;

use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class AccesoCuenta
{
    public const VERSION = 'version_sesion';
    public const DURACION_RECORDAR = 7 * 24 * 60;
    public const HORAS_CLAVE_TEMPORAL = 24;

    public static function iniciar(Request $request, Usuario $cuenta, bool $recordar): void
    {
        Auth::setRememberDuration(self::DURACION_RECORDAR);
        Auth::login($cuenta, $recordar);
        $request->session()->regenerate();
        $request->session()->put(self::VERSION, $cuenta->version_sesion);
    }

    public static function cerrar(Request $request, bool $revocarRecordatorio = false): void
    {
        if ($revocarRecordatorio) {
            Auth::logout();
        } else {
            Auth::logoutCurrentDevice();
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    public static function revocar(Usuario $cuenta): void
    {
        $cuenta->version_sesion++;
        $cuenta->setRememberToken(null);
        $cuenta->email_pendiente = null;
        $cuenta->email_pendiente_token = null;
        if ($cuenta->email !== null) {
            Password::broker()->deleteToken($cuenta);
        }
    }

    public static function emitirTemporal(Usuario $cuenta): string
    {
        $clave = Str::random(24);
        $cuenta->password = $clave;
        $cuenta->requiere_cambio_clave = true;
        $cuenta->clave_temporal_vence_at = now()->addHours(self::HORAS_CLAVE_TEMPORAL);
        $cuenta->clave_temporal_usada_at = null;
        self::revocar($cuenta);

        return $clave;
    }

    public static function cambiarClave(Usuario $cuenta, #[\SensitiveParameter] string $clave): void
    {
        $cuenta->password = $clave;
        $cuenta->requiere_cambio_clave = false;
        $cuenta->clave_temporal_vence_at = null;
        $cuenta->clave_temporal_usada_at = null;
        self::revocar($cuenta);
        $cuenta->save();
    }

    public static function recuperacionDisponible(): bool
    {
        if (! config('auth.recuperacion_correo')) {
            return false;
        }

        return match (config('mail.default')) {
            'array' => app()->environment('testing'),
            'smtp' => filled(config('mail.mailers.smtp.host')) || filled(config('mail.mailers.smtp.url')),
            default => false,
        };
    }
}
