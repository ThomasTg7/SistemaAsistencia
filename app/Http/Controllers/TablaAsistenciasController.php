<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\RegistroAsistencia;
use App\Models\Trabajador;
use App\Models\Empresa;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;

class TablaAsistenciasController extends Controller
{
    /**
     * Muestra la tabla de asistencias con filtros.
     */
    public function index(Request $request)
    {
        // Query base para obtener los registros con información del trabajador y la empresa
        $query = RegistroAsistencia::join('trabajadores', 'registro_asistencias.rut', '=', 'trabajadores.rut')
            ->join('empresas', 'trabajadores.empresa_id', '=', 'empresas.id')
            ->select(
                'registro_asistencias.id',
                'registro_asistencias.fecha',
                'registro_asistencias.hora',
                'registro_asistencias.tipo',
                'trabajadores.nombres',
                'trabajadores.apellidos',
                'trabajadores.rut',
                'trabajadores.turno',
                'empresas.nombre as empresa_nombre'
            );

        // Aplicar filtros si existen en la solicitud
        if ($request->filled('rut')) {
            $query->where('trabajadores.rut', 'LIKE', '%' . $request->rut . '%');
        }
        if ($request->filled('empresa_id')) {
            $query->where('trabajadores.empresa_id', $request->empresa_id);
        }
        if ($request->filled('fecha_inicio') && $request->filled('fecha_fin')) {
            $query->whereBetween('registro_asistencias.fecha', [$request->fecha_inicio, $request->fecha_fin]);
        }
        if ($request->filled('turno')) {
            $query->where('trabajadores.turno', $request->turno);
        }
        if ($request->filled('tipo')) {
            $query->where('registro_asistencias.tipo', $request->tipo);
        }

        $registros = $query->orderBy('registro_asistencias.fecha', 'desc')
                           ->orderBy('registro_asistencias.hora', 'desc')
                           ->paginate(50); // Paginamos para manejar grandes cantidades de datos

        $empresas = Empresa::where('is_active', 1)->orderBy('nombre')->get();

        // Devolvemos la vista con los registros y los datos para los filtros
        return view('tabla_asistencias', [
            'registros' => $registros,
            'empresas' => $empresas,
            'filtros' => $request->all() // Para mantener los valores de los filtros en la vista
        ]);
    }

    /**
     * Actualiza un registro de asistencia.
     */
    public function update(Request $request, $id)
    {
        // 1. Validar la contraseña primero
        $passwordValidation = $this->verifyPassword($request->input('password'));
        if (!$passwordValidation['success']) {
            return response()->json($passwordValidation, 401);
        }

        // 2. Validar los datos del registro
        $validator = Validator::make($request->all(), [
            'fecha' => 'required|date_format:Y-m-d',
            'hora' => 'required|date_format:H:i:s',
            'tipo' => 'required|in:INGRESO,SALIDA,HORAS EXTRAS',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Datos inválidos.', 'errors' => $validator->errors()], 422);
        }

        try {
            $registro = RegistroAsistencia::findOrFail($id);
            $registro->update($request->only(['fecha', 'hora', 'tipo']));
            
            return response()->json(['success' => true, 'message' => 'Registro actualizado correctamente.']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Error al actualizar el registro.'], 500);
        }
    }

    /**
     * Elimina un registro de asistencia.
     */
    public function destroy(Request $request, $id)
    {
        // 1. Validar la contraseña primero
        $passwordValidation = $this->verifyPassword($request->input('password'));
        if (!$passwordValidation['success']) {
            return response()->json($passwordValidation, 401);
        }

        try {
            $registro = RegistroAsistencia::findOrFail($id);
            $registro->delete();
            
            return response()->json(['success' => true, 'message' => 'Registro eliminado correctamente.']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Error al eliminar el registro.'], 500);
        }
    }

    /**
     * Verifica la contraseña del usuario autenticado.
     */
    private function verifyPassword($password)
    {
        if (!$password) {
            return ['success' => false, 'message' => 'Se requiere contraseña para realizar esta acción.'];
        }

        if (!Hash::check($password, Auth::user()->password)) {
            return ['success' => false, 'message' => 'La contraseña es incorrecta.'];
        }

        return ['success' => true];
    }
}
