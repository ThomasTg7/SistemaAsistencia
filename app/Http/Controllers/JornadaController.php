<?php

namespace App\Http\Controllers;

use App\Asistencia\CorregirJornada;
use App\Asistencia\MarcaRechazada;
use App\Asistencia\VentanaTurno;
use App\Models\Jornada;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Correcciones del administrador. Siempre piden contraseña y motivo, y dejan rastro. */
class JornadaController extends Controller
{
    private const CONFIRMACION = ['motivo' => 'required|string|max:500', 'password' => 'required|string|current_password'];

    private const MENSAJES = ['password.current_password' => 'La contraseña es incorrecta.'];

    public function __construct(private readonly CorregirJornada $corregir) {}

    public function update(Request $request, Jornada $jornada): JsonResponse
    {
        $datos = $request->validate([
            'ingreso' => 'required|date_format:Y-m-d\TH:i',
            'salida' => 'present|nullable|date_format:Y-m-d\TH:i',
            'extra' => 'present|nullable|date_format:Y-m-d\TH:i',
        ] + self::CONFIRMACION, self::MENSAJES);

        return $this->guardar($jornada, $datos, 'Jornada corregida.');
    }

    /** Quita las horas de la jornada; las marcas originales se conservan. */
    public function anular(Request $request, Jornada $jornada): JsonResponse
    {
        return $this->guardar($jornada, $request->validate(self::CONFIRMACION, self::MENSAJES), 'Jornada anulada.');
    }

    private function guardar(Jornada $jornada, array $datos, string $mensaje): JsonResponse
    {
        $hora = fn (string $campo) => isset($datos[$campo]) ? CarbonImmutable::parse($datos[$campo], VentanaTurno::ZONA) : null;

        try {
            if (collect(['ingreso', 'salida', 'extra'])->contains(fn (string $campo) => $hora($campo)?->isFuture())) {
                throw new MarcaRechazada('Esa hora todavía no ocurre.');
            }
            $this->corregir->corregir(
                $jornada, $hora('ingreso'), $hora('salida'), $hora('extra'), $datos['motivo'], request()->user()->usuario,
            );
        } catch (MarcaRechazada $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => $mensaje]);
    }
}
