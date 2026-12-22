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
use App\Personas\ReglasPersona;
use App\Support\CodigoQr;
use App\Support\Rut;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB; // Importar DB para transacciones
use Illuminate\Support\Facades\Log; // Importar Log
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TrabajadorController extends Controller
{
    /**
     * Muestra la lista de trabajadores y empresas, aplicando filtros si existen.
     */
    public function index(Request $request)
    {
        $query = Trabajador::with(['empresa', 'turnoHabitual']);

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
            'filtros' => ['buscar_rut' => $request->buscar_rut, 'empresa_id' => $request->empresa_id],
        ]);
    }

    /** Ficha que se abre dentro de la pantalla Personas. */
    public function ficha(Trabajador $trabajador): View
    {
        $trabajador->load(['empresa', 'turnoHabitual']);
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

            $trabajador = Trabajador::create([
                'empresa_id' => $request->empresa_id,
                'nombres' => $request->nombres,
                'apellidos' => $request->apellidos,
                'rut' => $request->rut,
                'fecha_ingreso' => $request->fecha_ingreso,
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

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Trabajador creado exitosamente.',
                    'trabajador' => $trabajador
                ], 201);
            }

            return redirect()->route('trabajadores.index')->with('success', 'Trabajador creado exitosamente');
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
            $trabajador = Trabajador::findOrFail($request->id);
            
            $nombreBancoFinal = ($request->banco === 'Otro') ? $request->banco_otro : $request->banco;
            
            $trabajador->update([
                'empresa_id' => $request->empresa_id,
                'nombres' => $request->nombres,
                'apellidos' => $request->apellidos,
                'fecha_ingreso' => $request->fecha_ingreso,
                'turno_id' => $request->turno_id,
                'banco' => $nombreBancoFinal,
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

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Trabajador actualizado exitosamente.'
                ]);
            }

            return redirect()->route('trabajadores.index')->with('success', 'Trabajador actualizado exitosamente');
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

    /**
     * Elimina un trabajador, su archivo QR asociado y TODOS sus registros de asistencia.
     */
    public function destroy(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:trabajadores,id',
            'clave' => 'required|string|in:ELIMINAR' // Validamos la clave directamente aquí
        ]);

        if ($validator->fails()) {
            // Si la clave es incorrecta, el validador fallará
            if ($validator->errors()->has('clave')) {
                 return response()->json(['success' => false, 'message' => 'Clave incorrecta'], 422);
            }
            return response()->json(['success' => false, 'message' => 'Datos inválidos', 'errors' => $validator->errors()], 400);
        }

        // ✅ INICIO DE CAMBIOS: Usar transacción
        DB::beginTransaction(); // Iniciar transacción

        try {
            $trabajador = Trabajador::findOrFail($request->id);
            $rutTrabajador = $trabajador->rut; // Guardar el RUT antes de borrar al trabajador

            // 1. Eliminar el archivo QR si existe
            if ($trabajador->qr_code) {
                $qrFilePath = public_path($trabajador->qr_code);
                if (File::exists($qrFilePath)) {
                    File::delete($qrFilePath);
                }
            }

            // 2. Eliminar al trabajador; la base borra en cascada jornadas, marcas y cambios de turno
            $trabajador->delete();
            Log::warning("Trabajador {$rutTrabajador} eliminado por el usuario: " . auth()->user()->usuario);

            DB::commit(); // Confirmar la transacción si todo fue bien

            return response()->json(['success' => true, 'message' => 'Trabajador y todos sus registros de asistencia eliminados exitosamente']);

        } catch (\Exception $e) {
            DB::rollBack(); // Revertir la transacción en caso de error
            Log::error('Error al eliminar el trabajador y sus registros: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Error al eliminar el trabajador y sus registros: ' . $e->getMessage()], 500);
        }
        // ✅ FIN DE CAMBIOS
    }

    /** Asigna otro turno solo para una fecha. Repetir la fecha reemplaza el cambio. */
    public function guardarCambioTurno(Request $request, Trabajador $trabajador): JsonResponse
    {
        $datos = $request->validate([
            'fecha' => 'required|date_format:Y-m-d',
            'turno_id' => $this->reglaTurno($trabajador->empresa_id),
        ]);

        if ($trabajador->jornadas()->where('fecha', $datos['fecha'])->whereNotNull('ingreso_at')->exists()) {
            return response()->json(['message' => 'Esa fecha ya tiene asistencia registrada.'], 422);
        }

        $trabajador->cambiosTurno()->updateOrCreate(['fecha' => $datos['fecha']], ['turno_id' => $datos['turno_id']]);

        return response()->json(['message' => 'Cambio de turno guardado.'], 201);
    }

    public function eliminarCambioTurno(Trabajador $trabajador, int $cambio): JsonResponse
    {
        $trabajador->cambiosTurno()->findOrFail($cambio)->delete();

        return response()->json(['message' => 'Cambio de turno eliminado.']);
    }

    /** El turno debe estar activo y ser de la empresa del trabajador. */
    private function reglaTurno(mixed $empresaId): array
    {
        return ['required', 'integer', Rule::exists('turnos', 'id')->where('empresa_id', $empresaId)->where('activo', true)];
    }
}
