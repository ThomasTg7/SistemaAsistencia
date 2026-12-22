<?php

namespace App\Http\Controllers;

use App\Asistencia\EjeTurnos;
use App\Asistencia\EstadoJornada;
use App\Asistencia\ReporteAsistencia;
use App\Asistencia\VentanaTurno;
use App\Models\Empresa;
use App\Models\Jornada;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HistorialController extends Controller
{
    public function __construct(private readonly ReporteAsistencia $reporte) {}

    public function index(Request $request): View
    {
        $filtros = $this->filtros($request);
        $ahora = CarbonImmutable::now(VentanaTurno::ZONA);

        // Sin una búsqueda, la pantalla abre en el último día con asistencia.
        if (! $request->boolean('todos') && ! array_intersect_key($filtros, array_flip(['desde', 'hasta', 'rut', 'estado']))) {
            $ultimo = Jornada::whereNotNull('ingreso_at')->where('fecha', '<=', $ahora->toDateString())->max('fecha');
            $filtros += $ultimo ? array_fill_keys(['desde', 'hasta'], substr($ultimo, 0, 10)) : [];
        }
        $dia = ($filtros['desde'] ?? 0) === ($filtros['hasta'] ?? 1) ? $filtros['desde'] : null;
        $consulta = $this->reporte->consulta($filtros);
        $jornadas = (clone $consulta)->with(['correcciones', 'marcas'])->paginate(50)->withQueryString();

        return view('historial_asistencia', [
            'filtros' => $filtros,
            'empresas' => Empresa::with(['turnos' => fn ($q) => $q->orderBy('hora_entrada')])->orderBy('nombre')->get(),
            'estados' => EstadoJornada::cases(),
            'ahora' => $ahora,
            'dia' => $dia,
            'dias' => $this->dias($dia, $ahora),
            'eje' => EjeTurnos::para($jornadas->flatMap(fn (Jornada $j) => array_map(
                fn ($hora) => $hora === null ? null : EjeTurnos::hora($j->fecha->toDateString(), $hora),
                [$j->ingreso_at, $j->salida_at, $j->extra_at],
            ))),
            'totales' => [
                'jornadas' => (clone $consulta)->count(),
                'horas_extra' => (int) (clone $consulta)->sum('horas_extra'),
                'por_resolver' => (clone $consulta)->porResolver($ahora)->count(),
            ],
            'jornadas' => $jornadas,
        ]);
    }

    /**
     * La semana del día elegido, del más antiguo al más reciente. Son bloques fijos de siete días
     * contados desde hoy, para que la tira no se mueva al tocar un día.
     *
     * @return Collection<int, array{fecha: string, dia: CarbonImmutable, pendiente: bool}>
     */
    private function dias(?string $elegido, CarbonImmutable $ahora): Collection
    {
        $hoy = $ahora->startOfDay();
        $atras = $elegido === null ? 0 : max(0, (int) round(CarbonImmutable::parse($elegido, VentanaTurno::ZONA)->diffInDays($hoy)));
        $ultimo = $hoy->subDays(intdiv($atras, 7) * 7);
        $pendientes = Jornada::porResolver($ahora)
            ->whereBetween('fecha', [$ultimo->subDays(6)->toDateString(), $ultimo->toDateString()])
            ->get(['id', 'fecha'])->map(fn (Jornada $j) => $j->fecha->toDateString())->flip();

        return collect(range(6, 0))->map(fn (int $i) => $ultimo->subDays($i))->map(fn (CarbonImmutable $dia) => [
            'fecha' => $dia->toDateString(), 'dia' => $dia->locale('es'), 'pendiente' => $pendientes->has($dia->toDateString()),
        ]);
    }

    /** Descarga con los mismos filtros de la pantalla. */
    public function generarExcel(Request $request): StreamedResponse
    {
        $filtros = $this->filtros($request);
        $empresa = isset($filtros['empresa_id']) ? Empresa::find($filtros['empresa_id'])->nombre : 'Todas las empresas';

        return $this->descargar($filtros, 'Asistencia_'.Str::slug($empresa, '_'));
    }

    public function generarExcelBackup(): StreamedResponse
    {
        return $this->descargar([], 'BACKUP_COMPLETO_Asistencias');
    }

    /** Vacía jornadas, marcas y correcciones. Conserva trabajadores, empresas y turnos. */
    public function eliminarTodosLosRegistros(Request $request): JsonResponse
    {
        if ($request->input('clave') !== 'ELIMINAR') {
            return response()->json(['message' => 'Escribe ELIMINAR para confirmar.'], 422);
        }

        $total = Jornada::query()->delete();
        Log::warning('Registros de asistencia eliminados', ['usuario' => $request->user()->usuario, 'jornadas' => $total]);

        return response()->json(['message' => 'Se eliminaron todos los registros de asistencia.']);
    }

    /** @return array<string, mixed> Solo los filtros con valor. */
    private function filtros(Request $request): array
    {
        $validador = Validator::make($request->query(), [
            'empresa_id' => 'nullable|integer|exists:empresas,id',
            'turno_id' => 'nullable|integer|exists:turnos,id',
            'rut' => 'nullable|string|max:60',
            'desde' => 'nullable|date_format:Y-m-d',
            'hasta' => 'nullable|date_format:Y-m-d',
            'estado' => ['nullable', Rule::in([ReporteAsistencia::POR_RESOLVER, ...array_column(EstadoJornada::cases(), 'value')])],
        ]);
        if ($validador->fails()) {
            throw (new ValidationException($validador))->redirectTo(route('historial.index'));
        }

        return array_filter($validador->validated(), fn ($valor) => $valor !== null);
    }

    private function descargar(array $filtros, string $nombre): StreamedResponse
    {
        ini_set('memory_limit', '512M');
        set_time_limit(300);
        $escritor = new Xlsx($this->reporte->excel($filtros));
        $fecha = CarbonImmutable::now(VentanaTurno::ZONA)->format('Y-m-d_H-i');

        return response()->streamDownload(fn () => $escritor->save('php://output'), "{$nombre}_{$fecha}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
