<?php

namespace App\Http\Controllers;

use App\Models\Trabajador;
use App\Models\Empresa;
use App\Models\CambioTurno;
use App\Models\Turno;
use App\Support\Rut;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB; // Importar DB para transacciones
use Illuminate\Support\Facades\Log; // Importar Log
// Importar clases de Endroid QR Code
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Illuminate\Validation\Rule;

class TrabajadorController extends Controller
{
    /**
     * Muestra la lista de trabajadores y empresas, aplicando filtros si existen.
     */
    public function index(Request $request)
    {
        $query = Trabajador::with(['empresa', 'turnoHabitual']);

        if ($request->filled('buscar_rut')) {
            $query->where('rut', 'LIKE', '%' . $request->buscar_rut . '%');
        }

        if ($request->filled('empresa_id')) {
            $query->where('empresa_id', $request->empresa_id);
        }

        $trabajadores = $query->orderBy('apellidos', 'asc')->get();
        
        // 1. Para el filtro de búsqueda (Activas + Inactivas con trabajadores)
        $empresas_para_filtro = Empresa::where(function ($query) {
                                        // Opción 1: La empresa está activa
                                        $query->where('is_active', 1)
                                              // Opción 2: La empresa está inactiva PERO tiene trabajadores
                                              ->orWhere(function ($subQuery) {
                                                  $subQuery->where('is_active', 0)
                                                           ->has('trabajadores');
                                              });
                                    })
                                    ->orderBy('nombre')
                                    ->get();

        // 2. Para el modal de CREAR (Solo Activas)
        $empresas_activas = Empresa::where('is_active', 1)->orderBy('nombre')->get();

        // 3. Para el modal de EDICIÓN (TODAS, para mostrar la selección actual aunque sea inactiva)
        $empresas_todas = Empresa::orderBy('nombre')->get();


        return view('trabajadores', [
            'trabajadores' => $trabajadores,
            'empresas' => $empresas_para_filtro, // Usada en el filtro de búsqueda
            'empresas_activas' => $empresas_activas, // Usada en el modal de CREAR
            'empresas_todas' => $empresas_todas, // Usada en el modal de EDITAR
            'turnos' => Turno::where('activo', true)->orderBy('hora_entrada')->get(),
            'filtros' => [
                'buscar_rut' => $request->buscar_rut,
                'empresa_id' => $request->empresa_id
            ]
        ]);
    }

    /**
     * Crea un nuevo trabajador, le asigna una empresa y genera su QR.
     */
    public function store(Request $request)
    {
        $request->merge(['rut' => Rut::normalizar((string) $request->input('rut'))]);

        $validator = Validator::make($request->all(), [
            'empresa_id' => 'required|exists:empresas,id,is_active,1',
            'nombres' => 'required|string|max:255',
            'apellidos' => 'required|string|max:255',
            'rut' => ['required', 'regex:/^\d{7,8}-[\dK]$/', 'unique:trabajadores,rut'],
            'fecha_ingreso' => 'required|date',
            'turno_id' => $this->reglaTurno($request->input('empresa_id')),
            'banco' => 'nullable|string|max:100',
            'banco_otro' => 'nullable|string|max:100',
            'tipo_cuenta' => 'nullable|string|max:50',
            'numero_cuenta' => 'nullable|string|max:50',
            'numero_contacto' => 'nullable|string|max:20',
            'domicilio' => 'nullable|string|max:255',
            'afp' => 'nullable|string|max:100',
            'sistema_salud' => 'nullable|in:FONASA,ISAPRE',
        ], ['rut.regex' => 'Escribe el RUT como 12345678-5.']);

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
            $qrPath = public_path('qrcodes');
            if (!File::exists($qrPath)) {
                File::makeDirectory($qrPath, 0755, true);
            }

            $qrFileName = $request->rut . '.png';
            $qrFilePath = $qrPath . '/' . $qrFileName;

            $qrCode = new QrCode(
                $request->rut,
                new Encoding('UTF-8'),
                ErrorCorrectionLevel::High,
                300,
                10,
                RoundBlockSizeMode::Margin
            );

            $writer = new PngWriter();
            $result = $writer->write($qrCode);
            file_put_contents($qrFilePath, $result->getString());

            $nombreBancoFinal = ($request->banco === 'Otro') ? $request->banco_otro : $request->banco;

            $trabajador = Trabajador::create([
                'empresa_id' => $request->empresa_id,
                'nombres' => $request->nombres,
                'apellidos' => $request->apellidos,
                'rut' => $request->rut,
                'fecha_ingreso' => $request->fecha_ingreso,
                'turno_id' => $request->turno_id,
                'qr_code' => 'qrcodes/' . $qrFileName,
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
            'nombres' => 'required|string|max:255',
            'apellidos' => 'required|string|max:255',
            'fecha_ingreso' => 'required|date',
            'turno_id' => $this->reglaTurno($request->input('empresa_id')),
            'banco' => 'nullable|string|max:100',
            'banco_otro' => 'nullable|string|max:100',
            'tipo_cuenta' => 'nullable|string|max:50',
            'numero_cuenta' => 'nullable|string|max:50',
            'numero_contacto' => 'nullable|string|max:20',
            'domicilio' => 'nullable|string|max:255',
            'afp' => 'nullable|string|max:100',
            'sistema_salud' => 'nullable|in:FONASA,ISAPRE',
        ]);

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
