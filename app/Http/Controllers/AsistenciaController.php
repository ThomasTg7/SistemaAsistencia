<?php

namespace App\Http\Controllers;

use App\Asistencia\FaltantesTurno;
use App\Asistencia\MarcaRechazada;
use App\Asistencia\OrigenMarca;
use App\Asistencia\RegistrarMarca;
use App\Asistencia\ResultadoMarca;
use App\Asistencia\TipoMarca;
use App\Asistencia\TurnoVigente;
use App\Asistencia\VentanaTurno;
use App\Models\Empresa;
use App\Models\Marca;
use App\Models\Turno;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class AsistenciaController extends Controller
{
    public function __construct(private readonly RegistrarMarca $registrarMarca) {}

    public function index(): View
    {
        $empresas = auth()->user()->can('asistencia.faltantes') ? Empresa::where('is_active', true)->orderBy('nombre')
            ->with(['turnos' => fn ($q) => $q->where('activo', true)->orderBy('hora_entrada')])
            ->get() : collect();

        $ultimas = auth()->user()->can('historial.ver')
            ? Marca::with('jornada.trabajador')->whereHas('jornada')->where('origen', '!=', OrigenMarca::Automatica)->orderByDesc('id')->limit(5)->get() : collect();

        // La última confirmación pertenece a esta sesión y debe seguir dentro del alcance actual.
        $operacion = session('asistencia.ultima_operacion');
        $ultimaPropia = $operacion ? Marca::with('jornada.trabajador')->whereHas('jornada')
            ->where('usuario', auth()->id())->where('operacion', $operacion)->first() : null;

        return view('registro_asistencia', compact('empresas', 'ultimas', 'ultimaPropia'));
    }

    /** Marca por QR o RUT, con la hora del servidor. */
    public function registrar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'rut' => 'required|string|max:20',
            'tipo' => ['required', Rule::enum(TipoMarca::class)],
            'operacion' => 'nullable|uuid',
            'confirmada' => 'sometimes|boolean',
            'origen' => ['required', Rule::in([OrigenMarca::Qr->value, OrigenMarca::Rut->value])],
        ]);

        $operacion = $datos['operacion'] ?? null;
        if ($operacion && ($anterior = $this->comprobante($request, $operacion))) {
            return $anterior;
        }
        $respuesta = $this->responder(fn () => $this->registrarMarca->registrar(
            $datos['rut'],
            TipoMarca::from($datos['tipo']),
            CarbonImmutable::now(),
            OrigenMarca::from($datos['origen']),
            $request->user()->usuario,
            operacion: $operacion,
            confirmarSalidaTemprana: ! $request->boolean('confirmada'),
        ));

        // Una petición simultánea pudo confirmar la marca durante el bloqueo del trabajador.
        if ($operacion && ! $respuesta->isSuccessful()) {
            return $this->comprobante($request, $operacion) ?? $respuesta;
        }

        if ($operacion && $respuesta->isSuccessful()) {
            $request->session()->put('asistencia.ultima_operacion', $operacion);
        }

        return $respuesta;
    }

    public function confirmar(Request $request, string $operacion): JsonResponse
    {
        return $this->comprobante($request, $operacion)
            ?? response()->json(['message' => 'No se encontró una confirmación para esta marca.'], 404);
    }

    private function comprobante(Request $request, string $operacion): ?JsonResponse
    {
        $marca = Marca::with('jornada.trabajador')->whereHas('jornada')->where('usuario', $request->user()->usuario)
            ->where('operacion', $operacion)->first();
        if (! $marca) {
            return null;
        }

        $persona = $marca->jornada->trabajador;
        if ($request->isMethod('post') && ($marca->tipo->value !== $request->tipo ||
            $marca->origen->value !== $request->origen || $persona->rut !== \App\Support\Rut::normalizar($request->rut))) {
            return response()->json(['message' => 'Este comprobante corresponde a otra marca.'], 409);
        }

        return response()->json(['success' => true, 'message' => 'Marca original confirmada a las '.$marca->marcada_at->format('H:i').'.',
            'data' => ['nombres' => $persona->nombres, 'apellidos' => $persona->apellidos, 'rut' => $persona->rut,
                'tipo' => $marca->tipo->value, 'hora' => $marca->marcada_at->format('H:i'),
                'horas_extra' => $marca->jornada->horas_extra, 'salida_automatica' => $marca->jornada->salida_automatica]])
            ->header('Cache-Control', 'private, no-store');
    }

    /** Registro manual del administrador, con hora elegida. Fuera de ventana exige jornada y motivo. */
    public function registrarExtraordinario(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'rut' => 'required|string|max:20',
            'tipo' => ['required', Rule::enum(TipoMarca::class)],
            'fecha' => 'required|date_format:Y-m-d',
            'hora' => 'required|date_format:H:i',
            'fecha_jornada' => 'nullable|date_format:Y-m-d',
            'motivo' => 'nullable|string|max:500',
        ]);
        $momento = CarbonImmutable::parse("{$datos['fecha']} {$datos['hora']}", VentanaTurno::ZONA);

        return $this->responder(function () use ($datos, $momento, $request) {
            if ($momento->isFuture()) {
                throw new MarcaRechazada('Esa hora todavía no ocurre.');
            }

            return $this->registrarMarca->registrar(
                $datos['rut'],
                TipoMarca::from($datos['tipo']),
                $momento,
                OrigenMarca::Manual,
                $request->user()->usuario,
                $datos['fecha_jornada'] ?? null,
                $datos['motivo'] ?? null,
            );
        });
    }

    /** Quiénes faltan por marcar en la jornada abierta de un turno. */
    public function buscarFaltantes(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'turno_id' => 'required|integer',
            'tipo' => ['required', Rule::enum(TipoMarca::class)],
        ]);
        $turno = Turno::findOrFail($datos['turno_id']);
        $tipo = TipoMarca::from($datos['tipo']);
        $fecha = TurnoVigente::fecha($turno, CarbonImmutable::now());

        ['total' => $total, 'trabajadores' => $faltantes] = FaltantesTurno::consultar($turno, $fecha, $tipo);

        return response()->json([
            'fecha' => $fecha,
            'total' => $total,
            'trabajadores' => $faltantes->map->only(['nombres', 'apellidos', 'rut'])->values(),
        ]);
    }

    /** @param Closure(): ResultadoMarca $registrar */
    private function responder(Closure $registrar): JsonResponse
    {
        try {
            $r = $registrar();
        } catch (MarcaRechazada $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'fuera_de_ventana' => $e->fueraDeVentana,
                ...($e->porConfirmar === null ? [] : ['confirmar' => true, 'persona' => $e->porConfirmar]),
            ], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'message' => 'No se pudo registrar. Intenta otra vez.'], 500);
        }

        $jornada = $r->jornada;
        $hora = match ($r->tipo) {
            TipoMarca::Ingreso => $jornada->ingreso_at,
            TipoMarca::Salida => $jornada->salida_at,
            TipoMarca::Extra => $jornada->extra_at,
        };

        return response()->json([
            'success' => true,
            'message' => $r->mensaje,
            'data' => [
                'tipo' => $r->tipo->value,
                'nombres' => $jornada->trabajador->nombres,
                'apellidos' => $jornada->trabajador->apellidos,
                'rut' => $jornada->trabajador->rut,
                'hora' => $hora->format('H:i'),
                'horas_extra' => $jornada->horas_extra,
                'salida_automatica' => $r->salidaAutomatica,
            ],
        ], 201);
    }
}
