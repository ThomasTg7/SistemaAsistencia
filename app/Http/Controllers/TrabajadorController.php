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
use Illuminate\Support\Facades\Log;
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
        $query = Trabajador::with(['empresa', 'turnoHabitual']);
        $activo = $request->input('activo', 'activos');
        $activo = in_array($activo, ['activos', 'inactivos', 'todos'], true) ? $activo : 'activos';
        if ($activo !== 'todos') {
            $query->where('activo', $activo === 'activos');
        }

        if ($request->filled('buscar_rut')) {
            $query->buscar((string) $request->buscar_rut);
        }

        if ($request->filled('empresa_id')) {
            $query->where('empresa_id', $request->empresa_id);
        }

        return view('trabajadores', [
            'trabajadores' => $query->orderBy('nombres')->orderBy('apellidos')->get(),
            'estados' => (new TableroTurnos(CarbonImmutable::now()))->personas(),
            // Las desactivadas siguen visibles para no perder la empresa actual de sus trabajadores.
            'empresas' => Empresa::orderBy('nombre')->get(),
            'turnos' => Turno::where('activo', true)->orderBy('hora_entrada')->get(),
            'filtros' => ['buscar_rut' => $request->buscar_rut, 'empresa_id' => $request->empresa_id, 'activo' => $activo],
        ]);
    }

    /** Ficha que se abre dentro de la pantalla Personas. */
    public function ficha(Trabajador $trabajador): View
    {
        $trabajador->load(['empresa', 'turnoHabitual', 'periodosActividad' => fn ($q) => $q->orderBy('id')]);
        $jornadas = $trabajador->jornadas()->whereNotNull('ingreso_at')->orderByDesc('fecha')->limit(5)->get();

        return view('personas.ficha', [
            'persona' => $trabajador,
            'estado' => (new TableroTurnos(CarbonImmutable::now()))->personas()[$trabajador->id] ?? null,
            'ahora' => CarbonImmutable::now(VentanaTurno::ZONA),
            'jornadas' => $jornadas,
            'eje' => EjeTurnos::para($jornadas->flatMap(fn (Jornada $j) => array_map(
                fn ($hora) => $hora === null ? null : EjeTurnos::hora($j->fecha->toDateString(), $hora),
                [$j->ingreso_at, $j->salida_at, $j->extra_at],
            ))),
            'cambios' => $trabajador->cambiosTurno()->with('turno')->where('fecha', '>=', TurnoVigente::hoy())->orderBy('fecha')->get(),
            'turnos' => Turno::where('empresa_id', $trabajador->empresa_id)->where('activo', true)->orderBy('hora_entrada')->get(),
            'urlResolver' => auth()->user()->isAdmin() && $trabajador->activo
                && BajaOperativa::jornadasAbiertas()->where('trabajador_id', $trabajador->id)->exists()
                ? BajaOperativa::urlResolver(['rut' => $trabajador->rut])
                : null,
        ]);
    }

    /** Imagen QR de la credencial, generada al momento. */
    public function qr(Trabajador $trabajador): Response
    {
        return response(CodigoQr::png($trabajador->rut), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=3600']);
    }

    /**
     * Crea un nuevo trabajador, le asigna una empresa y genera su QR.
     */
    public function store(Request $request)
    {
        $request->merge(['rut' => Rut::normalizar((string) $request->input('rut'))]);

        $validator = Validator::make($request->all(), [
            'empresa_id' => 'required|exists:empresas,id,is_active,1',
            'rut' => [...ReglasPersona::rut(), 'unique:trabajadores,rut'],
            'turno_id' => $this->reglaTurno($request->input('empresa_id')),
            'banco_otro' => 'nullable|string|max:100',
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

                $trabajador = Trabajador::create([
                    'empresa_id' => $request->empresa_id,
                    'nombres' => $request->nombres,
                    'apellidos' => $request->apellidos,
                    'rut' => $request->rut,
                    'fecha_ingreso' => CarbonImmutable::parse($request->fecha_ingreso)->toDateString(),
                    'turno_id' => $request->turno_id,
                    'qr_code' => CodigoQr::guardar($request->rut),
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
                    'trabajador' => $trabajador
                ], 201);
            }

            return redirect()->route('trabajadores.index')->with('success', 'Trabajador creado exitosamente');
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error al crear trabajador: ' . $e->getMessage());
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Error al crear el trabajador: ' . $e->getMessage()], 500);
            }
            return redirect()->back()->with('error', 'Error al crear el trabajador: '.$e->getMessage())->withInput();
        }
    }

    /**
     * Actualiza los datos de un trabajador.
     */
    public function update(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:trabajadores,id',
            'empresa_id' => 'required|exists:empresas,id',
            'turno_id' => $this->reglaTurno($request->input('empresa_id')),
            'banco_otro' => 'nullable|string|max:100',
            ...ReglasPersona::datos(),
        ], ReglasPersona::MENSAJES);

        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Errores de validación',
                    'errors' => $validator->errors()
                ], 422);
            }
            return redirect()->back()->withErrors($validator)->withInput();
        }

        try {
            DB::transaction(function () use ($request) {
                $trabajador = Trabajador::lockForUpdate()->findOrFail($request->id);
                $fechaIngreso = CarbonImmutable::parse($request->fecha_ingreso)->toDateString();
                $this->ajustarIngresoInicial($trabajador, $fechaIngreso);
                $origen = $trabajador->empresa_id;
                $trabajador->update([
                    'empresa_id' => $request->empresa_id,
                    'nombres' => $request->nombres,
                    'apellidos' => $request->apellidos,
                    'fecha_ingreso' => $fechaIngreso,
                    'turno_id' => $request->turno_id,
                    'banco' => $request->banco === 'Otro' ? $request->banco_otro : $request->banco,
                    'tipo_cuenta' => $request->tipo_cuenta,
                    'numero_cuenta' => $request->numero_cuenta,
                    'numero_contacto' => $request->numero_contacto,
                    'domicilio' => $request->domicilio,
                    'afp' => $request->afp,
                    'sistema_salud' => $request->sistema_salud,
                ]);

                // Un cambio pendiente hacia un turno de la empresa anterior ya no corresponde.
                $trabajador->cambiosTurno()->where('fecha', '>=', TurnoVigente::hoy())
                    ->whereHas('turno', fn ($t) => $t->where('empresa_id', '!=', $trabajador->empresa_id))
                    ->delete();
                if ($trabajador->wasChanged()) {
                    Actividad::registrar('personas.editar', $trabajador, [
                        'empresa_anterior' => $origen,
                        'turno_id' => $trabajador->turno_id,
                    ], $trabajador->empresa_id);
                }
            });

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Trabajador actualizado exitosamente.'
                ]);
            }

            return redirect()->route('trabajadores.index')->with('success', 'Trabajador actualizado exitosamente');
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error al actualizar trabajador: ' . $e->getMessage());
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Error al actualizar el trabajador: ' . $e->getMessage()], 500);
            }
            return redirect()->back()->with('error', 'Error al actualizar el trabajador')->withInput();
        }
    }

    /**
     * Obtiene los datos de un trabajador para mostrarlos en el modal de edición.
     */
    public function getTrabajador($id)
    {
        try {
            $trabajador = Trabajador::findOrFail($id);
            $cambios = $trabajador->cambiosTurno()->with('turno')->orderByDesc('fecha')->limit(10)->get();

            return response()->json($trabajador->toArray() + [
                'cambios_turno' => $cambios->map(fn (CambioTurno $c) => [
                    'id' => $c->id, 'fecha' => $c->fecha->toDateString(), 'turno' => $c->turno->nombre,
                ]),
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Trabajador no encontrado'], 404);
        }
    }

    public function baja(Request $request, Trabajador $trabajador): JsonResponse
    {
        $datos = $request->validate(['confirmar_cambios' => 'sometimes|integer|min:0']);

        return DB::transaction(function () use ($trabajador, $datos) {
            $trabajador = Trabajador::lockForUpdate()->findOrFail($trabajador->id);
            if (! $trabajador->activo) {
                return response()->json(['message' => 'La persona ya está inactiva.']);
            }
            $hoy = TurnoVigente::hoy();
            $cambios = $trabajador->cambiosTurno()->where('fecha', '>=', $hoy)->count();
            $bloqueo = BajaOperativa::comprobar(
                BajaOperativa::jornadasAbiertas()->where('trabajador_id', $trabajador->id),
                ['rut' => $trabajador->rut],
                $cambios,
                $datos['confirmar_cambios'] ?? 0,
            );
            if ($bloqueo !== null) {
                return $bloqueo;
            }

            $periodo = $trabajador->periodosActividad()->whereNull('fecha_retiro')->sole();
            $retiro = max($hoy, $periodo->fecha_ingreso->toDateString());
            $periodo->update(['fecha_retiro' => $retiro]);
            $trabajador->forceFill(['activo' => false])->save();
            Actividad::registrar('personas.baja', $trabajador, ['fecha_retiro' => $retiro], $trabajador->empresa_id);

            return response()->json(['message' => 'La persona quedó inactiva. Su historial se conserva.']);
        });
    }

    public function reactivar(Request $request, Trabajador $trabajador): JsonResponse
    {
        $datos = $request->validate(['fecha_ingreso' => 'required|date_format:Y-m-d']);

        return DB::transaction(function () use ($trabajador, $datos) {
            $trabajador = Trabajador::lockForUpdate()->findOrFail($trabajador->id);
            if ($trabajador->activo) {
                return response()->json(['message' => 'La persona ya está activa.']);
            }
            $empresa = Empresa::whereKey($trabajador->empresa_id)->sharedLock()->firstOrFail();
            if (! $empresa->is_active) {
                return response()->json(['message' => 'Reactiva la empresa antes de reactivar a esta persona.'], 409);
            }
            $ultimoRetiro = $trabajador->periodosActividad()->latest('id')->firstOrFail()->fecha_retiro->toDateString();
            if ($datos['fecha_ingreso'] < $ultimoRetiro) {
                throw ValidationException::withMessages(['fecha_ingreso' => 'El reingreso debe ocurrir el mismo día del último retiro o después.']);
            }

            $trabajador->periodosActividad()->create(['fecha_ingreso' => $datos['fecha_ingreso']]);
            $trabajador->forceFill(['activo' => true])->save();
            Actividad::registrar('personas.reactivar', $trabajador, ['fecha_ingreso' => $datos['fecha_ingreso']], $trabajador->empresa_id);

            return response()->json(['message' => 'La persona quedó activa con el mismo RUT.']);
        });
    }

    /** Asigna otro turno solo para una fecha. Repetir la fecha reemplaza el cambio. */
    public function guardarCambioTurno(Request $request, Trabajador $trabajador): JsonResponse
    {
        return DB::transaction(function () use ($request, $trabajador) {
            $trabajador = Trabajador::lockForUpdate()->findOrFail($trabajador->id);
            $empresa = Empresa::whereKey($trabajador->empresa_id)->sharedLock()->firstOrFail();
            if (! $trabajador->activo || ! $empresa->is_active) {
                return response()->json(['message' => 'La persona y su empresa deben estar activas.'], 409);
            }
            $datos = $request->validate([
                'fecha' => 'required|date_format:Y-m-d',
                'turno_id' => $this->reglaTurno($trabajador->empresa_id),
            ]);

            if ($trabajador->jornadas()->where('fecha', $datos['fecha'])->whereNotNull('ingreso_at')->exists()) {
                return response()->json(['message' => 'Esa fecha ya tiene asistencia registrada.'], 422);
            }

            $cambio = $trabajador->cambiosTurno()->updateOrCreate(['fecha' => $datos['fecha']], ['turno_id' => $datos['turno_id']]);
            Actividad::registrar('personas.turno_excepcional', $cambio, $datos, $trabajador->empresa_id);

            return response()->json(['message' => 'Cambio de turno guardado.'], 201);
        });
    }

    public function eliminarCambioTurno(Trabajador $trabajador, int $cambio): JsonResponse
    {
        return DB::transaction(function () use ($trabajador, $cambio) {
            $trabajador = Trabajador::lockForUpdate()->findOrFail($trabajador->id);
            Empresa::whereKey($trabajador->empresa_id)->sharedLock()->firstOrFail();
            $cambio = $trabajador->cambiosTurno()->findOrFail($cambio);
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
        if ($trabajador->jornadas()->where('fecha', '<', $fechaIngreso)->exists()) {
            throw ValidationException::withMessages(['fecha_ingreso' => 'Ya hay jornadas anteriores a esa fecha de ingreso.']);
        }
        $periodo->update(['fecha_ingreso' => $fechaIngreso]);
    }

    /** El turno debe estar activo y ser de la empresa del trabajador. */
    private function reglaTurno(mixed $empresaId): array
    {
        return ['required', 'integer', Rule::exists('turnos', 'id')->where('empresa_id', $empresaId)->where('activo', true)];
    }
}
