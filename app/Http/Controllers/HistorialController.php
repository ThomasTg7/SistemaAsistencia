<?php

namespace App\Http\Controllers;

use App\Asistencia\EstadoJornada;
use App\Asistencia\ReporteAsistencia;
use App\Asistencia\VentanaTurno;
use App\Models\Empresa;
use App\Models\Jornada;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
        $consulta = $this->reporte->consulta($filtros);

        return view('historial_asistencia', [
            'filtros' => $filtros,
            'empresas' => Empresa::with(['turnos' => fn ($q) => $q->orderBy('hora_entrada')])->orderBy('nombre')->get(),
            'estados' => EstadoJornada::cases(),
            'ahora' => CarbonImmutable::now(),
            'totales' => [
                'jornadas' => (clone $consulta)->count(),
                'completas' => (clone $consulta)->where('por_revisar', false)->whereNotNull('salida_at')->count(),
                'horas_extra' => (int) (clone $consulta)->sum('horas_extra'),
                'por_revisar' => (clone $consulta)->where('por_revisar', true)->count(),
            ],
            'jornadas' => $consulta->with('correcciones')->paginate(50)->withQueryString(),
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
            'estado' => ['nullable', Rule::enum(EstadoJornada::class)],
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
