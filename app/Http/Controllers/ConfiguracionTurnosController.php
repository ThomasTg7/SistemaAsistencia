<?php

namespace App\Http\Controllers;

use App\Models\ConfiguracionTurno;
use App\Models\Empresa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ConfiguracionTurnosController extends Controller
{
    /**
     * Muestra la página de configuración con la lista de empresas ACTIVAS.
     */
    public function index()
    {
        try {
            $empresas = Empresa::where('is_active', true)->orderBy('nombre')->get();
            return view('configuracion_turnos', compact('empresas'));
        } catch (\Exception $e) {
            Log::error('Error al cargar la página de configuración de turnos: ' . $e->getMessage());
            return redirect()->route('inicio')->with('error', 'No se pudo cargar la página de configuración.');
        }
    }

    /**
     * Obtiene los horarios de una empresa específica (para AJAX).
     * Si no existen, los crea con valores por defecto.
     */
    public function obtener(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'empresa_id' => 'required|exists:empresas,id'
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'ID de empresa no válido.'], 422);
        }

        try {
            $empresaId = $request->query('empresa_id');

            // Intenta obtener el turno 'dia', o lo crea si no existe
            $turnoDia = ConfiguracionTurno::firstOrCreate(
                ['empresa_id' => $empresaId, 'nombre_turno' => 'dia'],
                [
                    'inicio_turno' => '07:00:00',
                    'fin_turno' => '16:00:00',
                    'inicio_horas_extras' => '16:00:00',
                    'fin_horas_extras' => '18:30:00'
                ]
            );

            // Intenta obtener el turno 'noche', o lo crea si no existe
            $turnoNoche = ConfiguracionTurno::firstOrCreate(
                ['empresa_id' => $empresaId, 'nombre_turno' => 'noche'],
                [
                    'inicio_turno' => '17:00:00',
                    'fin_turno' => '01:00:00',
                    'inicio_horas_extras' => '01:00:00',
                    'fin_horas_extras' => '03:00:00'
                ]
            );

            return response()->json([
                'success' => true,
                'data' => [
                    'dia' => $turnoDia,
                    'noche' => $turnoNoche
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('Error al obtener turnos para la empresa: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Error interno al obtener los horarios.'], 500);
        }
    }

    /**
     * Actualiza la configuración de turnos para una empresa específica.
     */
    public function actualizar(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'empresa_id' => 'required|exists:empresas,id',
            'inicio_turno_dia' => 'required|date_format:H:i',
            'fin_turno_dia' => 'required|date_format:H:i',
            'inicio_horas_extras_dia' => 'required|date_format:H:i', // Cambiado a required
            'fin_horas_extras_dia' => 'nullable|date_format:H:i',
            'inicio_turno_noche' => 'required|date_format:H:i',
            'fin_turno_noche' => 'required|date_format:H:i',
            'inicio_horas_extras_noche' => 'required|date_format:H:i', // Cambiado a required
            'fin_horas_extras_noche' => 'nullable|date_format:H:i',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Errores de validación', 'errors' => $validator->errors()], 422);
        }

        try {
            $empresaId = $request->empresa_id;
            DB::beginTransaction();

            // ✅ LÓGICA MODIFICADA: Asegura que el inicio de HE es el que envía el JS
            // y maneja los campos 'fin' nulos
            ConfiguracionTurno::updateOrInsert(
                ['empresa_id' => $empresaId, 'nombre_turno' => 'dia'],
                [
                    'inicio_turno' => $request->inicio_turno_dia . ':00',
                    'fin_turno' => $request->fin_turno_dia . ':00',
                    'inicio_horas_extras' => $request->inicio_horas_extras_dia . ':00', // Toma el valor del JS
                    'fin_horas_extras' => $request->fin_horas_extras_dia ? $request->fin_horas_extras_dia . ':00' : '00:00:00'
                ]
            );

            ConfiguracionTurno::updateOrInsert(
                ['empresa_id' => $empresaId, 'nombre_turno' => 'noche'],
                [
                    'inicio_turno' => $request->inicio_turno_noche . ':00',
                    'fin_turno' => $request->fin_turno_noche . ':00',
                    'inicio_horas_extras' => $request->inicio_horas_extras_noche . ':00', // Toma el valor del JS
                    'fin_horas_extras' => $request->fin_horas_extras_noche ? $request->fin_horas_extras_noche . ':00' : '00:00:00'
                ]
            );

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Configuración de turnos actualizada correctamente.'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al actualizar configuración de turnos: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Error al actualizar la configuración.'], 500);
        }
    }

    /**
     * ✅ FUNCIÓN MODIFICADA
     * Crea una nueva empresa y sus turnos por defecto, o pregunta si se desea reactivar una existente.
     */
    public function crearEmpresa(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nombre_empresa' => 'required|string|max:255'
        ], [
            'nombre_empresa.required' => 'El nombre de la empresa es obligatorio.'
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        try {
            $nombreEmpresa = $request->nombre_empresa;
            // Buscar CUALQUIER empresa con ese nombre (activa o inactiva)
            $empresaExistente = Empresa::where('nombre', $nombreEmpresa)->first();

            if ($empresaExistente) {
                if ($empresaExistente->is_active) {
                    // Si está activa, es un duplicado
                    return response()->json([
                        'success' => false,
                        'message' => 'Ya existe una empresa activa con este nombre.'
                    ], 409); // 409 Conflict
                } else {
                    // Si está inactiva, preguntar si se quiere reactivar
                    return response()->json([
                        'success' => false,
                        'confirmation_required' => true,
                        'message' => "La empresa '{$nombreEmpresa}' ya existe pero está desactivada. ¿Deseas reactivarla?",
                        'empresa' => $empresaExistente
                    ], 200); // 200 OK (con payload de confirmación)
                }
            }
            
            // --- INICIO DE CAMBIO ---
            // Si no existe, crearla JUNTO con sus turnos en una transacción
            DB::beginTransaction();

            $nuevaEmpresa = Empresa::create(['nombre' => $nombreEmpresa]);

            // Crear turno día por defecto
            ConfiguracionTurno::create([
                'empresa_id' => $nuevaEmpresa->id,
                'nombre_turno' => 'dia',
                'inicio_turno' => '07:00:00',
                'fin_turno' => '16:00:00',
                'inicio_horas_extras' => '16:00:00',
                'fin_horas_extras' => '18:30:00'
            ]);

            // Crear turno noche por defecto
            ConfiguracionTurno::create([
                'empresa_id' => $nuevaEmpresa->id,
                'nombre_turno' => 'noche',
                'inicio_turno' => '17:00:00',
                'fin_turno' => '01:00:00',
                'inicio_horas_extras' => '01:00:00',
                'fin_horas_extras' => '03:00:00'
            ]);

            DB::commit();
            // --- FIN DE CAMBIO ---

            return response()->json([
                'success' => true,
                'message' => 'Empresa y turnos por defecto creados exitosamente.',
                'empresa' => $nuevaEmpresa
            ], 201); // 201 Created

        } catch (\Exception $e) {
            DB::rollBack(); // Revertir si algo falló
            Log::error('Error al crear empresa y turnos: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'No se pudo crear la empresa.'], 500);
        }
    }

    /**
     * Desactiva una empresa (borrado lógico).
     * Nota: Recibe {empresa} por Route-Model Binding
     */
    public function desactivarEmpresa(Empresa $empresa)
    {
        try {
            $empresa->is_active = false;
            $empresa->save();

            return response()->json([
                'success' => true,
                'message' => "La empresa '{$empresa->nombre}' ha sido desactivada."
            ]);

        } catch (\Exception $e) {
            Log::error("Error al desactivar empresa ID {$empresa->id}: " . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'No se pudo desactivar la empresa.'], 500);
        }
    }

    /**
     * Reactiva una empresa que estaba desactivada.
     * Nota: Recibe {empresa} por Route-Model Binding
     */
    public function reactivarEmpresa(Empresa $empresa)
    {
        try {
            $empresa->is_active = true;
            $empresa->save();

            return response()->json([
                'success' => true,
                'message' => "La empresa '{$empresa->nombre}' ha sido reactivada.",
                'empresa' => $empresa
            ]);

        } catch (\Exception $e) {
            Log::error("Error al reactivar empresa ID {$empresa->id}: " . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'No se pudo reactivar la empresa.'], 500);
        }
    }
}
