<?php

namespace App\Http\Controllers;

use App\Asistencia\EjeTurnos;
use App\Asistencia\EstadoJornada;
use App\Asistencia\ReporteAsistencia;
use App\Asistencia\VentanaTurno;
use App\Models\Empresa;
use App\Models\Jornada;
use App\Models\ScheduledReportConfig;
use App\Models\Turno;
use App\Support\Actividad;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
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
            'envio' => $request->user()->can('administrar') ? ScheduledReportConfig::actual() : null,
            'horaRecomendada' => $request->user()->can('administrar') ? ScheduledReportConfig::horaRecomendada() : null,
            'temporadas' => DB::table('temporadas')->orderByDesc('desde')->get(),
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

    /** Envía una vez al correo escrito. Solo si se pide, ese correo queda también para el envío diario. */
    public function enviarCorreo(Request $request): RedirectResponse
    {
        $filtros = $this->filtros($request);
        $diario = $request->boolean('diario');
        $datos = $request->validate([
            'destino' => 'required|string|email:rfc|max:254',
            'cantidad' => 'required|integer|min:0',
            'operacion' => 'required|uuid',
            'diario' => 'sometimes|boolean',
            'hora' => 'nullable|date_format:H:i',
            // Cambiar el envío diario exige la contraseña, igual que en Correo de asistencia.
            'current_password' => $diario ? ['required', 'string', 'current_password'] : ['nullable'],
        ], [
            'destino.email' => 'Escribe una sola dirección válida.',
            'current_password.required' => 'Escribe tu contraseña para guardar el envío diario.',
            'current_password.current_password' => 'La contraseña actual es incorrecta.',
        ]);
        $destino = $datos['destino'];
        if ($diario && ScheduledReportConfig::actual()->en_proceso) {
            return back()->withInput()->withErrors(['diario' => 'Hay un envío diario en curso o sin confirmar. Elige «No, solo por esta vez» o revísalo en Correo de asistencia.']);
        }
        $cantidad = (int) $datos['cantidad'];
        if ($cantidad !== $this->reporte->consulta($filtros)->count()) {
            return back()->withErrors(['cantidad' => 'Cambió la cantidad de jornadas. Revisa el historial antes de enviar.']);
        }
        if (! app()->environment('testing') && config('mail.default') !== 'smtp') {
            return back()->withErrors(['correo' => 'El servicio de correo no está configurado.']);
        }
        if (! Cache::add('historial-correo:'.$datos['operacion'], true, 600)) {
            return back()->withErrors(['correo' => 'Esta solicitud ya se procesó. Revisa la bandeja de destino.']);
        }

        $fecha = CarbonImmutable::now(VentanaTurno::ZONA)->format('Y-m-d_H-i');
        $texto = $cantidad
            ? "El Excel adjunto contiene {$cantidad} jornadas seleccionadas en Historial. Horas de Santiago de Chile."
            : 'Este es un correo de prueba de Asistencia. No hay jornadas para los filtros seleccionados. No se adjuntan datos personales.';
        try {
            $envio = Mail::raw($texto, function (Message $mensaje) use ($destino, $filtros, $cantidad, $fecha) {
                $mensaje->to($destino)->subject($cantidad ? "Historial de asistencia · {$fecha}" : 'Prueba de correo de asistencia');
                if ($cantidad) {
                    $libro = $this->reporte->excel($filtros, incluirAusentes: false);
                    $archivo = fopen('php://memory', 'w+b');
                    try {
                        (new Xlsx($libro))->save($archivo);
                        rewind($archivo);
                        $mensaje->attachData(stream_get_contents($archivo), "Asistencia_{$fecha}.xlsx", [
                            'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        ]);
                    } finally {
                        fclose($archivo);
                        $libro->disconnectWorksheets();
                    }
                }
            });
        } catch (\Throwable) {
            $envio = null;
        }
        if (! $envio) {
            return back()->withErrors(['correo' => 'No se pudo confirmar el envío. Revisa la bandeja antes de volver a intentarlo.']);
        }
        Actividad::registrar($cantidad ? 'asistencia.enviar_excel' : 'asistencia.probar_correo', null, ['jornadas' => $cantidad, 'destino' => $destino]);

        $estado = ($cantidad ? 'Excel enviado a ' : 'Correo de prueba enviado a ').$destino.'.';
        if ($diario) {
            $estado .= ScheduledReportConfig::usarCorreo($destino, activar: true, hora: $datos['hora'] ?? null)
                ? ' También lo recibirá todos los días a las '.ScheduledReportConfig::actual()->hora.'.'
                : ' No se pudo guardar para el envío diario. Configúralo en Correo de asistencia.';
        }

        return back()->with('estado', $estado);
    }

    /** @return array<string, mixed> Solo los filtros con valor. */
    private function filtros(Request $request): array
    {
        $validador = Validator::make($request->query(), [
            'empresa_id' => 'nullable|integer',
            'turno_id' => 'nullable|integer',
            'rut' => 'nullable|string|max:60',
            'sin_salida' => 'nullable|boolean',
            'periodo' => 'nullable|in:mes,mes_anterior,anio,anio_anterior',
            'temporada' => 'nullable|integer|exists:temporadas,id',
            'desde' => 'nullable|date_format:Y-m-d',
            'hasta' => 'nullable|date_format:Y-m-d'.($request->filled('desde') ? '|after_or_equal:desde' : ''),
            'estado' => ['nullable', Rule::in([ReporteAsistencia::POR_RESOLVER, ...array_column(EstadoJornada::cases(), 'value')])],
        ]);
        if ($validador->fails()) {
            throw (new ValidationException($validador))->redirectTo(route('historial.index'));
        }

        $datos = $validador->validated();
        if (isset($datos['periodo'])) {
            $hoy = CarbonImmutable::now(VentanaTurno::ZONA);
            $base = match ($datos['periodo']) {
                'mes_anterior' => $hoy->subMonthNoOverflow(),
                'anio_anterior' => $hoy->subYearNoOverflow(),
                default => $hoy,
            };
            $mes = str_starts_with($datos['periodo'], 'mes');
            $datos['desde'] = ($mes ? $base->startOfMonth() : $base->startOfYear())->toDateString();
            $datos['hasta'] = ($mes ? $base->endOfMonth() : $base->endOfYear())->toDateString();
            unset($datos['periodo'], $datos['temporada']);
        } elseif (isset($datos['temporada'])) {
            $rango = DB::table('temporadas')->find($datos['temporada']);
            $datos['desde'] = $rango->desde;
            $datos['hasta'] = $rango->hasta;
            unset($datos['temporada']);
        }
        if (isset($datos['empresa_id'])) {
            Empresa::findOrFail($datos['empresa_id']);
        }
        if (isset($datos['turno_id'])) {
            Turno::findOrFail($datos['turno_id']);
        }

        return array_filter($datos, fn ($valor) => $valor !== null);
    }

    private function descargar(array $filtros, string $nombre): StreamedResponse
    {
        ini_set('memory_limit', '512M');
        set_time_limit(300);
        $escritor = new Xlsx($this->reporte->excel($filtros));
        Actividad::registrar('Exportación Excel', null, array_intersect_key($filtros, array_flip(['desde', 'hasta', 'turno_id'])), $filtros['empresa_id'] ?? null);
        $fecha = CarbonImmutable::now(VentanaTurno::ZONA)->format('Y-m-d_H-i');

        return response()->streamDownload(fn () => $escritor->save('php://output'), "{$nombre}_{$fecha}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
