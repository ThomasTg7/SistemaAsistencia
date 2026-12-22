<?php

namespace App\Http\Controllers;

use App\Asistencia\MarcaRechazada;
use App\Asistencia\OrigenMarca;
use App\Asistencia\RegistrarMarca;
use App\Asistencia\ResultadoMarca;
use App\Asistencia\TipoMarca;
use App\Asistencia\TurnoVigente;
use App\Asistencia\VentanaTurno;
use App\Models\Empresa;
use App\Models\Jornada;
use App\Models\Marca;
use App\Models\Trabajador;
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
        $empresas = Empresa::where('is_active', true)->orderBy('nombre')
            ->with(['turnos' => fn ($q) => $q->where('activo', true)->orderBy('hora_entrada')])
            ->get();

        $ultimas = Marca::with('trabajador')->where('origen', '!=', OrigenMarca::Automatica)->orderByDesc('id')->limit(5)->get();

        return view('registro_asistencia', compact('empresas', 'ultimas'));
    }

    /** Marca por QR o RUT, con la hora del servidor. */
    public function registrar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'rut' => 'required|string|max:20',
            'tipo' => ['required', Rule::enum(TipoMarca::class)],
            'origen' => ['required', Rule::in([OrigenMarca::Qr->value, OrigenMarca::Rut->value])],
        ]);

        return $this->responder(fn () => $this->registrarMarca->registrar(
            $datos['rut'],
            TipoMarca::from($datos['tipo']),
            CarbonImmutable::now(),
            OrigenMarca::from($datos['origen']),
            $request->user()->usuario,
        ));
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
            'turno_id' => 'required|integer|exists:turnos,id',
            'tipo' => ['required', Rule::enum(TipoMarca::class)],
        ]);
        $turno = Turno::findOrFail($datos['turno_id']);
        $tipo = TipoMarca::from($datos['tipo']);
        $fecha = TurnoVigente::fecha($turno, CarbonImmutable::now());

        $trabajadores = TurnoVigente::trabajadores($turno, $fecha);
        $jornadas = Jornada::where('fecha', $fecha)->whereNotNull('ingreso_at')
            ->whereIn('trabajador_id', $trabajadores->modelKeys())->get()->keyBy('trabajador_id');

        $faltantes = $trabajadores->filter(function (Trabajador $t) use ($jornadas, $tipo) {
            $jornada = $jornadas->get($t->id);

            return match ($tipo) {
                TipoMarca::Ingreso => $jornada === null,
                TipoMarca::Salida => $jornada !== null && $jornada->salida_at === null,
                TipoMarca::Extra => $jornada?->salida_at !== null && $jornada->extra_at === null,
            };
        });

        return response()->json([
            'fecha' => $fecha,
            'total' => $trabajadores->count(),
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
