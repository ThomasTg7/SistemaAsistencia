<?php

namespace App\Http\Controllers;

use App\Models\Trabajador;
use App\Models\Empresa;
use App\Models\RegistroAsistencia; // Asegúrate de importar el modelo RegistroAsistencia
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
use Illuminate\Support\Str;

class TrabajadorController extends Controller
{
    /**
     * Muestra la lista de trabajadores y empresas, aplicando filtros si existen.
     */
    public function index(Request $request)
    {
        $query = Trabajador::with('empresa');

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
        $validator = Validator::make($request->all(), [
            'empresa_id' => 'required|exists:empresas,id,is_active,1',
            'nombres' => 'required|string|max:255',
            'apellidos' => 'required|string|max:255',
            'rut' => 'required|string|max:10|unique:trabajadores,rut',
            'fecha_ingreso' => 'required|date',
            'turno' => 'required|in:Día,Noche',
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
                'turno' => $request->turno,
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
            'turno' => 'required|in:Día,Noche',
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
                'turno' => $request->turno,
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
            return response()->json($trabajador);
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

            // 2. Eliminar TODOS los registros de asistencia asociados al RUT
            RegistroAsistencia::where('rut', $rutTrabajador)->delete();
            Log::info("Registros de asistencia eliminados para el RUT: {$rutTrabajador}");

            // 3. Eliminar al trabajador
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
}
