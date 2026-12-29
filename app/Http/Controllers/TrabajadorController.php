<?php

namespace App\Http\Controllers;

use App\Asistencia\EjeTurnos;
use App\Asistencia\TableroTurnos;
use App\Asistencia\TurnoVigente;
use App\Asistencia\VentanaTurno;
use App\Models\Trabajador;
use App\Models\Empresa;
use App\Models\CambioTurno;
use App\Models\Jornada;
use App\Models\Turno;
use App\Personas\BajaOperativa;
use App\Personas\ConsultaPersonas;
use App\Personas\OperarPersonas;
use App\Personas\ReglasPersona;
use App\Support\Actividad;
use App\Support\CodigoQr;
use App\Support\Rut;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TrabajadorController extends Controller
{
    /**
     * Muestra la lista de trabajadores y empresas, aplicando filtros si existen.
     */
    public function index(Request $request)
    {
        [$consulta, $estados, $filtros] = ConsultaPersonas::filtrar($request->query());
        [$ingresoDesde, $ingresoHasta] = ReglasPersona::limitesIngreso();

        return view('trabajadores', [
            'trabajadores' => $consulta->with(['empresa', 'turnoHabitual'])
                ->orderBy('nombres')->orderBy('apellidos')->orderBy('id')->paginate(50)->withQueryString(),
            'estados' => $estados,
            // Las desactivadas siguen visibles para no perder la empresa actual de sus trabajadores.
            'empresas' => Empresa::orderBy('nombre')->get(),
            'turnos' => Turno::where('activo', true)->orderBy('hora_entrada')->get(),
            'filtros' => $filtros,
            'ingresoDesde' => $ingresoDesde,
            'ingresoHasta' => $ingresoHasta,
        ]);
    }

    /** Ficha que se abre dentro de la pantalla Personas. */
    public function ficha(Request $request, int $trabajador): Response
    {
        $usuario = $request->user();
        $trabajador = $this->personaVisible($trabajador, $usuario->can('personas.datos_privados'));
        $trabajador->load(['empresa', 'turnoHabitual', 'periodosActividad' => fn ($q) => $q->orderBy('id')]);
        $jornadas = $usuario->can('historial.ver')
            ? $trabajador->jornadas()->whereNotNull('ingreso_at')->orderByDesc('fecha')->limit(5)->get()
            : collect();
        $puedeAsignar = $usuario->can('personas.turnos');
        $puedeBaja = $usuario->can('personas.estado') && $trabajador->activo;
        $cambios = OperarPersonas::cambiosProgramados($trabajador);
        $abiertas = $puedeBaja && BajaOperativa::jornadasAbiertas()
            ->where('trabajador_id', $trabajador->id)->exists();
        $ahora = CarbonImmutable::now(VentanaTurno::ZONA);

        return response()->view('personas.ficha', [
            'persona' => $trabajador,
            'estado' => $usuario->can('asistencia.faltantes') ? ((new TableroTurnos($ahora))->personas()[$trabajador->id] ?? null) : null,
            'ahora' => $ahora,
            'jornadas' => $jornadas,
            'eje' => EjeTurnos::para($jornadas->flatMap(fn (Jornada $j) => array_map(
                fn ($hora) => $hora === null ? null : EjeTurnos::hora($j->fecha->toDateString(), $hora),
                [$j->ingreso_at, $j->salida_at, $j->extra_at],
            ))),
            'cambios' => $puedeAsignar ? (clone $cambios)->with('turno')->orderBy('fecha')->get() : collect(),
            'cambiosFuturos' => $puedeBaja ? $cambios->count() : 0,
            'turnos' => $puedeAsignar
                ? Turno::where('empresa_id', $trabajador->empresa_id)->where('activo', true)->orderBy('hora_entrada')->get()
                : collect(),
            'destinos' => $puedeAsignar && $usuario->can('personas.editar')
                ? Empresa::whereKeyNot($trabajador->empresa_id)->where('is_active', true)
                    ->with(['turnos' => fn ($q) => $q->where('activo', true)->orderBy('hora_entrada')])->orderBy('nombre')->get()
                : collect(),
            'hayJornadasSinSalida' => $abiertas,
            'urlResolver' => $abiertas && $usuario->can('historial.ver') ? BajaOperativa::urlResolver(['rut' => $trabajador->rut]) : null,
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    /** Imagen QR de la credencial, generada al momento. */
    public function qr(Request $request, int $trabajador): Response
    {
        $persona = Trabajador::query()->select(['id', 'empresa_id', 'rut'])->findOrFail($trabajador);
        $imagen = CodigoQr::png($persona->rut);
        if ($request->boolean('descargar')) {
            Actividad::registrar('personas.credenciales.descargar', $persona, [], $persona->empresa_id);
        }

        return response($imagen, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store']);
    }

    /**
     * Crea un nuevo trabajador y le asigna una empresa y su turno inicial.
     */
    public function store(Request $request)
    {
        $privados = $request->user()->can('personas.datos_privados');
        $this->autorizarPrivados($request, $privados);
        if (filter_var($request->input('empresa_id'), FILTER_VALIDATE_INT) !== false) {
            abort_unless($request->user()->empresaPermitida($request->empresa_id), 404);
        }
        $request->merge(['rut' => Rut::normalizar((string) $request->input('rut'))]);

        $validator = Validator::make($request->all(), [
            'empresa_id' => 'required|integer|exists:empresas,id',
            'rut' => [...ReglasPersona::rut(), 'unique:trabajadores,rut'],
            'turno_id' => $this->reglaTurno($request->input('empresa_id')),
            'banco_otro' => ReglasPersona::BANCO_OTRO,
            ...ReglasPersona::datos(),
        ], ReglasPersona::MENSAJES);

        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Errores de validación.',
                    'errors' => $validator->errors()
                ], 422);
            }
            return redirect()->back()->withErrors($validator)->withInput();
        }

        try {
            $nombreBancoFinal = ($request->banco === 'Otro') ? $request->banco_otro : $request->banco;

            $trabajador = DB::transaction(function () use ($request, $nombreBancoFinal) {
                $empresa = Empresa::whereKey($request->empresa_id)->sharedLock()->firstOrFail();
                if (! $empresa->is_active) {
                    throw ValidationException::withMessages(['empresa_id' => 'La empresa está desactivada.']);
                }
                OperarPersonas::turnoActivo($empresa->id, $request->turno_id);

                $trabajador = Trabajador::create([
                    'empresa_id' => $request->empresa_id,
                    'nombres' => $request->nombres,
                    'apellidos' => $request->apellidos,
                    'rut' => $request->rut,
                    'fecha_ingreso' => CarbonImmutable::parse($request->fecha_ingreso)->toDateString(),
                    'turno_id' => $request->turno_id,
                    'banco' => $nombreBancoFinal,
                    'tipo_cuenta' => $request->tipo_cuenta,
                    'numero_cuenta' => $request->numero_cuenta,
                    'numero_contacto' => $request->numero_contacto,
                    'domicilio' => $request->domicilio,
                    'afp' => $request->afp,
                    'sistema_salud' => $request->sistema_salud,
                ]);
                Actividad::registrar('personas.crear', $trabajador, [], $trabajador->empresa_id);

                return $trabajador;
            });

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Trabajador creado exitosamente.',
                    'trabajador' => $trabajador->only(Trabajador::CAMPOS_OPERATIVOS),
                ], 201);
            }

            return redirect()->route('trabajadores.index')->with('success', 'Trabajador creado exitosamente');
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            report($e);
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Error al crear el trabajador.'], 500);
            }
            return redirect()->back()->with('error', 'Error al crear el trabajador.')->withInput();
        }
    }

    /**
     * Actualiza los datos de un trabajador.
     */
    public function update(Request $request)
    {
        $privados = $request->user()->can('personas.datos_privados');
        $this->autorizarPrivados($request, $privados);
        $datos = $request->validate([
            'id' => 'required|integer',
            'empresa_id' => 'sometimes|required|integer',
            'turno_id' => 'sometimes|required|integer',
            'confirmar_cambios' => 'sometimes|integer|min:0',
            'banco_otro' => ReglasPersona::BANCO_OTRO,
            ...ReglasPersona::datos(),
        ], ReglasPersona::MENSAJES);

        DB::transaction(function () use ($request, $datos, $privados) {
            $trabajador = Trabajador::select($this->camposVisibles($privados))->lockForUpdate()->findOrFail($datos['id']);
            $empresaId = (int) ($datos['empresa_id'] ?? $trabajador->empresa_id);
            $turnoId = isset($datos['turno_id']) ? (int) $datos['turno_id'] : $trabajador->turno_id;
            if ($empresaId !== $trabajador->empresa_id || $turnoId !== $trabajador->turno_id) {
                abort_unless($request->user()->can('personas.turnos'), 403);
                abort_unless($request->user()->empresaPermitida($empresaId), 404);
                if ($turnoId === null || ($empresaId !== $trabajador->empresa_id && ! isset($datos['turno_id']))) {
                    throw ValidationException::withMessages(['turno_id' => 'Elige un turno activo de la empresa de destino.']);
                }
                OperarPersonas::asignarTurno($trabajador, $empresaId, $turnoId, $datos['confirmar_cambios'] ?? 0);
            }

            $fechaIngreso = CarbonImmutable::parse($datos['fecha_ingreso'])->toDateString();
            $this->ajustarIngresoInicial($trabajador, $fechaIngreso);
            $cambios = ['nombres' => $datos['nombres'], 'apellidos' => $datos['apellidos'], 'fecha_ingreso' => $fechaIngreso];
            if ($privados) {
                $cambios += array_intersect_key($datos, array_flip(Trabajador::CAMPOS_PRIVADOS));
                if (($cambios['banco'] ?? null) === 'Otro') {
                    $cambios['banco'] = $datos['banco_otro'];
                }
            }
            $trabajador->fill($cambios);
            $campos = array_keys($trabajador->getDirty());
            if ($campos !== []) {
                $trabajador->save();
                Actividad::registrar('personas.editar', $trabajador, ['campos' => $campos], $trabajador->empresa_id);
            }
        });

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Trabajador actualizado exitosamente.']);
        }

        return redirect()->route('trabajadores.index')->with('success', 'Trabajador actualizado exitosamente');
    }

    /**
     * Obtiene los datos de un trabajador para mostrarlos en el modal de edición.
     */
    public function getTrabajador(Request $request, int $id): JsonResponse
    {
        $privados = $request->user()->can('personas.datos_privados');
        $trabajador = $this->personaVisible($id, $privados);
        $datos = $trabajador->only($this->camposVisibles($privados));
        if ($request->user()->can('personas.turnos')) {
            $datos['cambios_turno'] = $trabajador->cambiosTurno()->whereHas('turno')->with('turno')
                ->orderByDesc('fecha')->limit(10)->get()->map(fn (CambioTurno $c) => [
                    'id' => $c->id, 'fecha' => $c->fecha->toDateString(), 'turno' => $c->turno->nombre,
                ]);
        }

        return response()->json($datos, 200, ['Cache-Control' => 'private, no-store']);
    }

    public function baja(Request $request, Trabajador $trabajador): JsonResponse
    {
        $datos = $request->validate(['confirmar_cambios' => 'sometimes|integer|min:0']);
        OperarPersonas::baja($trabajador, $datos['confirmar_cambios'] ?? 0);

        return response()->json(['message' => 'La persona quedó inactiva. Su historial se conserva.']);
    }

    public function reactivar(Request $request, Trabajador $trabajador): JsonResponse
    {
        $datos = $request->validate(['fecha_ingreso' => ReglasPersona::fechaIngreso('date_format:Y-m-d')]);
        OperarPersonas::reactivar($trabajador, $datos['fecha_ingreso']);

        return response()->json(['message' => 'La persona quedó activa con el mismo RUT.']);
    }

    public function turnoHabitual(Request $request, Trabajador $trabajador): JsonResponse
    {
        $datos = $request->validate(['turno_id' => 'required|integer']);
        DB::transaction(function () use ($trabajador, $datos) {
            $persona = OperarPersonas::bloquear($trabajador->id);
            OperarPersonas::asignarTurno($persona, $persona->empresa_id, $datos['turno_id'], 0);
        });

        return response()->json(['message' => 'Turno habitual actualizado.']);
    }

    public function trasladar(Request $request, Trabajador $trabajador): JsonResponse
    {
        $datos = $request->validate([
            'empresa_id' => 'required|integer',
            'turno_id' => 'required|integer',
            'confirmar_cambios' => 'sometimes|integer|min:0',
        ]);
        abort_unless($request->user()->empresaPermitida($datos['empresa_id']), 404);
        DB::transaction(function () use ($trabajador, $datos) {
            $persona = OperarPersonas::bloquear($trabajador->id);
            OperarPersonas::asignarTurno($persona, $datos['empresa_id'], $datos['turno_id'], $datos['confirmar_cambios'] ?? 0);
        });

        return response()->json(['message' => 'Traslado registrado. Las jornadas anteriores se conservan.']);
    }

    /** Asigna otro turno solo para una fecha. Repetir la fecha reemplaza el cambio. */
    public function guardarCambioTurno(Request $request, Trabajador $trabajador): JsonResponse
    {
        $datos = $request->validate(['fecha' => 'required|date_format:Y-m-d', 'turno_id' => 'required|integer']);
        DB::transaction(function () use ($trabajador, $datos) {
            $persona = OperarPersonas::bloquear($trabajador->id);
            OperarPersonas::programarTurno($persona, $datos['fecha'], $datos['turno_id']);
        });

        return response()->json(['message' => 'Cambio de turno guardado.'], 201);
    }

    public function eliminarCambioTurno(Trabajador $trabajador, int $cambio): JsonResponse
    {
        return DB::transaction(function () use ($trabajador, $cambio) {
            $trabajador = Trabajador::lockForUpdate()->findOrFail($trabajador->id);
            Empresa::whereKey($trabajador->empresa_id)->sharedLock()->firstOrFail();
            $cambio = $trabajador->cambiosTurno()->findOrFail($cambio);
            if ($trabajador->jornadas()->withoutGlobalScope('empresa')->where('fecha', $cambio->fecha->toDateString())
                ->whereNotNull('ingreso_at')->exists()) {
                return response()->json(['message' => 'Esa fecha ya tiene asistencia registrada.'], 422);
            }
            Actividad::registrar('personas.quitar_turno_excepcional', $cambio, [
                'fecha' => $cambio->fecha->toDateString(),
                'turno_id' => $cambio->turno_id,
            ], $trabajador->empresa_id);
            $cambio->delete();

            return response()->json(['message' => 'Cambio de turno eliminado.']);
        });
    }

    private function ajustarIngresoInicial(Trabajador $trabajador, string $fechaIngreso): void
    {
        if ($fechaIngreso === $trabajador->fecha_ingreso) {
            return;
        }

        $periodo = $trabajador->periodosActividad()->oldest('id')->firstOrFail();
        if ($periodo->fecha_retiro !== null) {
            throw ValidationException::withMessages(['fecha_ingreso' => 'El período de ingreso original ya está cerrado.']);
        }
        if ($trabajador->jornadas()->withoutGlobalScope('empresa')->where('fecha', '<', $fechaIngreso)->exists()) {
            throw ValidationException::withMessages(['fecha_ingreso' => 'Ya hay jornadas anteriores a esa fecha de ingreso.']);
        }
        $periodo->update(['fecha_ingreso' => $fechaIngreso]);
    }

    private function personaVisible(int $id, bool $privados): Trabajador
    {
        return Trabajador::select($this->camposVisibles($privados))->findOrFail($id);
    }

    private function camposVisibles(bool $privados): array
    {
        return $privados ? [...Trabajador::CAMPOS_OPERATIVOS, ...Trabajador::CAMPOS_PRIVADOS] : Trabajador::CAMPOS_OPERATIVOS;
    }

    private function autorizarPrivados(Request $request, bool $privados): void
    {
        abort_if(! $privados && $request->hasAny([...Trabajador::CAMPOS_PRIVADOS, 'banco_otro']), 403);
    }

    /** El turno debe estar activo y ser de la empresa del trabajador. */
    private function reglaTurno(mixed $empresaId): array
    {
        return ['required', 'integer', Rule::exists('turnos', 'id')->where('empresa_id', $empresaId)->where('activo', true)];
    }
}
