<?php

namespace App\Http\Controllers;

use Illuminate\Routing\Controller;
use App\Models\Trabajador;
use App\Models\RegistroAsistencia;
use App\Models\Empresa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log; // Importar Log
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class HistorialController extends Controller
{
    /**
     * Mostrar página de historial de asistencias.
     */
    public function index()
    {
        try {
            // ✅ CAMBIO: Usamos la misma lógica del filtro de trabajadores
            // 1. Para el filtro (Activas + Inactivas con trabajadores)
            $empresas = Empresa::where(function ($query) {
                                    $query->where('is_active', 1)
                                          ->orWhere(function ($subQuery) {
                                              $subQuery->where('is_active', 0)
                                                       ->has('trabajadores');
                                          });
                                })
                                ->orderBy('nombre')
                                ->get();
                                
            $trabajadores = Trabajador::with('empresa')->orderBy('apellidos', 'asc')->get();
            return view('historial_asistencia', compact('trabajadores', 'empresas'));
        } catch (\Exception $e) {
            Log::error('Error al cargar la página de historial: ' . $e->getMessage());
            return redirect()->route('inicio')->with('error', 'No se pudo cargar el historial de asistencias.');
        }
    }

    /**
     * Obtener detalles de asistencia de un trabajador con filtros.
     */
    public function obtenerDetalles(Request $request)
    {
        $rut = $request->query('rut');
        $anio = $request->query('anio');
        $mes = $request->query('mes');
        $dia = $request->query('dia');

        if (!$rut) {
            return response()->json(['success' => false, 'message' => 'RUT no proporcionado'], 400);
        }

        try {
            $query = RegistroAsistencia::where('rut', $rut);
            if ($anio) $query->whereYear('fecha', $anio);
            if ($mes) $query->whereMonth('fecha', $mes);
            if ($dia) $query->whereDay('fecha', $dia);

            $registros = $query->orderBy('fecha', 'desc')->orderBy('hora', 'desc')->get()->groupBy('fecha');
            
            $trabajador = Trabajador::with('empresa')->where('rut', $rut)->first();

            if (!$trabajador) {
                return response()->json(['success' => false, 'message' => 'Trabajador no encontrado'], 404);
            }

            $detalles = [];
            foreach ($registros as $fecha => $registrosDia) {
                $detalle = [
                    'fecha' => Carbon::parse($fecha)->format('d/m/Y'),
                    'ingreso' => null,
                    'salida' => null,
                    'horas_extras' => null
                ];
                foreach ($registrosDia as $registro) {
                    // Convertir tipo a clave (ej: "HORAS EXTRAS" -> "horas_extras")
                    $tipoKey = strtolower(str_replace(' ', '_', $registro->tipo));

                    if (array_key_exists($tipoKey, $detalle)) {
                        $detalle[$tipoKey] = Carbon::parse($registro->hora)->format('H:i:s');
                    }
                }
                $detalles[] = $detalle;
            }

            return response()->json([
                'success' => true,
                'trabajador' => [
                    'nombres' => $trabajador->nombres,
                    'apellidos' => $trabajador->apellidos,
                    'rut' => $trabajador->rut,
                    'turno' => $trabajador->turno,
                    'empresa' => $trabajador->empresa ? $trabajador->empresa->nombre : 'Sin Asignar'
                ],
                'registros' => $detalles
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Error al obtener detalles: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Calcular asistencia para un trabajador en un rango de fechas.
     */
    public function calcularAsistencia(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'rut' => 'required|string',
            'fecha_inicio' => 'required|date_format:Y-m-d',
            'fecha_fin' => 'required|date_format:Y-m-d|after_or_equal:fecha_inicio',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        try {
            $rut = $request->rut;
            $fechaInicio = $request->fecha_inicio;
            $fechaFin = $request->fecha_fin;
            $trabajador = Trabajador::where('rut', $rut)->first();

            if (!$trabajador) {
                return response()->json(['success' => false, 'message' => 'Trabajador no encontrado'], 404);
            }

            $baseQuery = RegistroAsistencia::where('rut', $rut)
                                           ->whereBetween('fecha', [$fechaInicio, $fechaFin]);
            
            $ingresos = (clone $baseQuery)->where('tipo', 'INGRESO')->count();
            $salidas = (clone $baseQuery)->where('tipo', 'SALIDA')->count();
            $horasExtras = (clone $baseQuery)->where('tipo', 'HORAS EXTRAS')->count();

            return response()->json([
                'success' => true,
                'data' => ['ingreso' => $ingresos, 'salida' => $salidas, 'horas_extras' => $horasExtras],
                'trabajador' => ['nombres' => $trabajador->nombres, 'apellidos' => $trabajador->apellidos, 'rut' => $trabajador->rut],
                'periodo' => [
                    'inicio' => Carbon::parse($fechaInicio)->format('d/m/Y'),
                    'fin' => Carbon::parse($fechaFin)->format('d/m/Y')
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Error al calcular asistencia: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Error al calcular asistencia.'], 500);
        }
    }


    /**
     * Generar Excel de asistencias (Descarga normal filtrada).
     */
    public function generarExcel(Request $request)
    {
        $tipoDescarga = $request->query('turno', 'todos');
        $empresaId = $request->query('empresa_id'); // Filtro de empresa

        try {
            $spreadsheet = new Spreadsheet();
            $spreadsheet->removeSheetByIndex(0);

            // 1. Hoja de Resumen (Común para ambos tipos)
            $this->generarHojaResumen($spreadsheet, $empresaId);

            // 2. Hojas de Datos
            // ✅ CAMBIO: Generamos siempre primero el Bruto para que quede junto al Resumen
            $this->generarHojaBruto($spreadsheet, $empresaId);

            // ✅ NUEVO: Generamos la Hoja Optimizada inmediatamente después de la Bruta
            $this->generarHojaOptimizada($spreadsheet, $empresaId);

            // 3. Si no es solo bruto, generamos las hojas individuales después
            if ($tipoDescarga !== 'bruto') {
                $this->generarHojasPorTrabajador($spreadsheet, $empresaId);
            }

            $spreadsheet->setActiveSheetIndex(0);
            
            $fileName = $this->generarNombreArchivo($tipoDescarga, $empresaId);
            
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $fileName . '"');
            
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
            exit;
        } catch (\Exception $e) {
            Log::error('Error al generar Excel: ' . $e->getMessage());
            return back()->with('error', 'Error al generar el archivo Excel: ' . $e->getMessage());
        }
    }

    /**
     * ✅ NUEVA FUNCIÓN: Generar Excel de Backup (Siempre completo, sin filtros)
     */
    public function generarExcelBackup()
    {
        // Forzamos el tipo a 'todos' y el $empresaId a null (todas las empresas)
        $tipoDescarga = 'todos';
        $empresaId = null;

        try {
            $spreadsheet = new Spreadsheet();
            $spreadsheet->removeSheetByIndex(0);

            // 1. Hoja de Resumen (Todas las empresas)
            $this->generarHojaResumen($spreadsheet, $empresaId);
            
            // 2. Hojas de Datos (Completo + Bruto)
            // ✅ CAMBIO: Generamos el Bruto inmediatamente después del resumen
            $this->generarHojaBruto($spreadsheet, $empresaId);

            // ✅ NUEVO: Generamos la Hoja Optimizada inmediatamente después de la Bruta
            $this->generarHojaOptimizada($spreadsheet, $empresaId);
            
            // 3. Generamos las hojas individuales al final
            $this->generarHojasPorTrabajador($spreadsheet, $empresaId);

            $spreadsheet->setActiveSheetIndex(0);
            
            // Usamos un nombre de archivo específico para el backup
            $fecha = date('Y-m-d_H-i-s');
            $fileName = "BACKUP_COMPLETO_Asistencias_{$fecha}.xlsx";
            
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $fileName . '"');
            
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
            exit;
        } catch (\Exception $e) {
            Log::error('Error al generar Excel Backup: ' . $e->getMessage());
            // No podemos redirigir en una descarga, mostramos error
            echo "Error al generar el backup: " . $e->getMessage();
        }
    }

    /**
     * ✅ NUEVA FUNCIÓN: Eliminar TODOS los registros de asistencia
     */
    public function eliminarTodosLosRegistros(Request $request)
    {
        // 1. Validar que es Admin
        if (!auth()->user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'Acción no autorizada.'], 403);
        }

        // 2. Validar la clave
        $validator = Validator::make($request->all(), [
            'clave' => 'required|string|in:ELIMINAR',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Clave de confirmación incorrecta.'], 422);
        }

        try {
            // 3. Ejecutar el borrado (TRUNCATE es más rápido y resetea el ID)
            RegistroAsistencia::truncate();
            
            Log::warning('Todos los registros de asistencia fueron eliminados por el usuario: ' . auth()->user()->usuario);
            
            return response()->json(['success' => true, 'message' => '¡Todos los registros de asistencia han sido eliminados permanentemente!']);

        } catch (\Exception $e) {
            Log::error('Error al eliminar todos los registros: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Error del servidor al intentar eliminar los registros.'], 500);
        }
    }


    // ===================================================================
    // FUNCIONES PRIVADAS DE AYUDA PARA GENERAR EXCEL
    // (Refactorizadas para ser reutilizables)
    // ===================================================================

    /**
     * Genera la hoja de Resumen
     */
    private function generarHojaResumen($spreadsheet, $empresaId = null)
    {
        $summarySheet = new Worksheet($spreadsheet, 'Cuenta de asistencias');
        $spreadsheet->addSheet($summarySheet, 0);

        $summarySheet->fromArray([
            ['Nombres', 'Apellidos', 'RUT', 'Empresa', 'Turno', 'Año', 'Mes', 'Ingresos', 'Salidas', 'Horas Extras']
        ], NULL, 'A1');

        foreach (range('A', 'J') as $col) { 
            $summarySheet->getColumnDimension($col)->setWidth(22); 
        }
        
        $resumenQuery = DB::table('trabajadores as t')
            ->leftJoin('empresas as e', 't.empresa_id', '=', 'e.id')
            ->leftJoin('registro_asistencias as ra', 't.rut', '=', 'ra.rut')
            ->selectRaw('t.nombres, t.apellidos, t.rut, e.nombre as empresa_nombre, t.turno, YEAR(ra.fecha) as anio, MONTH(ra.fecha) as mes,
                SUM(CASE WHEN ra.tipo = ? THEN 1 ELSE 0 END) as Ingresos,
                SUM(CASE WHEN ra.tipo = ? THEN 1 ELSE 0 END) as Salidas,
                SUM(CASE WHEN ra.tipo = ? THEN 1 ELSE 0 END) as HorasExtras',
                ['INGRESO', 'SALIDA', 'HORAS EXTRAS'])
            ->groupBy('t.rut', 'e.nombre', 'anio', 'mes', 't.nombres', 't.apellidos', 't.turno')
            ->orderBy('t.nombres')->orderBy('anio')->orderBy('mes');

        if ($empresaId) {
            $resumenQuery->where('t.empresa_id', $empresaId);
        }

        $resumen = $resumenQuery->get()->map(fn($item) => (array)$item);
        $summarySheet->fromArray($resumen->toArray(), NULL, 'A2');
    }

    /**
     * Genera la hoja de datos en bruto (Registro Bruto).
     */
    private function generarHojaBruto($spreadsheet, $empresaId = null)
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Registro Bruto');
        $sheet->fromArray([['Nombres','Apellidos','RUT','Empresa','Fecha Turno','H. Ingreso','H. Salida','H. Extras','Turno']], NULL, 'A1');

        foreach (['A'=>25,'B'=>25,'C'=>15,'D'=>20,'E'=>20,'F'=>20,'G'=>20,'H'=>20,'I'=>15] as $col => $w) { 
            $sheet->getColumnDimension($col)->setWidth($w); 
        }

        $query = DB::table('trabajadores as t')
            ->leftJoin('empresas as e', 't.empresa_id', '=', 'e.id')
            ->leftJoin('registro_asistencias as ra', 't.rut', '=', 'ra.rut')
            ->selectRaw('t.nombres, t.apellidos, t.rut, e.nombre as empresa_nombre, ra.fecha,
                MAX(CASE WHEN ra.tipo = ? THEN ra.hora END) as ingreso,
                MAX(CASE WHEN ra.tipo = ? THEN ra.hora END) as salida,
                MAX(CASE WHEN ra.tipo = ? THEN ra.hora END) as horas_extras,
                t.turno', ['INGRESO', 'SALIDA', 'HORAS EXTRAS'])
            ->whereNotNull('ra.fecha') // Asegurarse de que hay registros
            ->groupBy('t.nombres', 't.apellidos', 't.rut', 'e.nombre', 'ra.fecha', 't.turno')
            ->orderBy('t.nombres')->orderBy('ra.fecha');
        
        if ($empresaId) {
            $query->where('t.empresa_id', $empresaId);
        }

        $sheet->fromArray($query->get()->map(fn($item) => (array)$item)->toArray(), NULL, 'A2');
    }

    /**
     * ✅ NUEVA FUNCION: Genera la Hoja Optimizada (Conteo binario 1/0)
     */
    private function generarHojaOptimizada($spreadsheet, $empresaId = null)
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Hoja Optimizada');
        $sheet->fromArray([['Nombres','Apellidos','RUT','Fecha','Ingreso','Salida','Horas Extras']], NULL, 'A1');

        // Ajustar anchos de columna
        foreach (['A'=>25,'B'=>25,'C'=>15,'D'=>15,'E'=>10,'F'=>10,'G'=>15] as $col => $w) { 
            $sheet->getColumnDimension($col)->setWidth($w); 
        }

        // Consulta optimizada con lógica binaria (1 si existe, 0 si no)
        $query = DB::table('trabajadores as t')
            ->leftJoin('empresas as e', 't.empresa_id', '=', 'e.id') // Necesario para el filtrado aunque no se muestre
            ->leftJoin('registro_asistencias as ra', 't.rut', '=', 'ra.rut')
            ->selectRaw('t.nombres, t.apellidos, t.rut, ra.fecha,
                MAX(CASE WHEN ra.tipo = ? THEN 1 ELSE 0 END) as ingreso,
                MAX(CASE WHEN ra.tipo = ? THEN 1 ELSE 0 END) as salida,
                MAX(CASE WHEN ra.tipo = ? THEN 1 ELSE 0 END) as horas_extras',
                ['INGRESO', 'SALIDA', 'HORAS EXTRAS'])
            ->whereNotNull('ra.fecha')
            ->groupBy('t.nombres', 't.apellidos', 't.rut', 'ra.fecha')
            ->orderBy('t.nombres')->orderBy('ra.fecha');
        
        if ($empresaId) {
            $query->where('t.empresa_id', $empresaId);
        }

        $sheet->fromArray($query->get()->map(fn($item) => (array)$item)->toArray(), NULL, 'A2');
    }

    /**
     * Genera una hoja de cálculo por cada trabajador (Registro Completo).
     */
    private function generarHojasPorTrabajador($spreadsheet, $empresaId = null)
    {
        $query = DB::table('trabajadores as t')
            ->leftJoin('empresas as e', 't.empresa_id', '=', 'e.id')
            ->leftJoin('registro_asistencias as ra', 't.rut', '=', 'ra.rut');

        if ($empresaId) {
            $query->where('t.empresa_id', $empresaId);
        }

        $registros = $query->selectRaw('t.rut, t.nombres, t.apellidos, t.turno, e.nombre as empresa_nombre, ra.fecha,
                MAX(CASE WHEN ra.tipo = ? THEN ra.hora END) as ingreso,
                MAX(CASE WHEN ra.tipo = ? THEN ra.hora END) as salida,
                MAX(CASE WHEN ra.tipo = ? THEN ra.hora END) as horas_extras',
                ['INGRESO', 'SALIDA', 'HORAS EXTRAS'])
            ->whereNotNull('ra.fecha')
            ->groupBy('t.rut', 't.nombres', 't.apellidos', 't.turno', 'e.nombre', 'ra.fecha')
            ->orderBy('t.nombres')->orderBy('ra.fecha')->get()->groupBy('rut');

        foreach ($registros as $rut => $asistencias) {
            $trabajador = $asistencias->first();
            $sheet = $spreadsheet->createSheet();
            
            $titulo = preg_replace('/[\\*\\/\\?\\[\\]:]/', '', $trabajador->nombres . ' ' . $trabajador->apellidos);
            $sheet->setTitle(substr($titulo, 0, 31));

            $sheet->fromArray([['Empresa', 'RUT', 'Turno', 'Fecha Turno', 'H. Ingreso', 'H. Salida', 'H. Extras']], NULL, 'A1');
            foreach (['A'=>20,'B'=>15,'C'=>15,'D'=>20,'E'=>20,'F'=>20,'G'=>20] as $col => $w) { 
                $sheet->getColumnDimension($col)->setWidth($w); 
            }

            $rowData = $asistencias->map(function($asistencia) use ($trabajador, $rut) {
                return [
                    $trabajador->empresa_nombre, $rut, $trabajador->turno,
                    $asistencia->fecha ?? 'S/R', $asistencia->ingreso ?? 'S/R',
                    $asistencia->salida ?? 'S/R', $asistencia->horas_extras ?? 'S/R'
                ];
            });
            $sheet->fromArray($rowData->toArray(), NULL, "A2");
        }
    }

    /**
     * Generar nombre de archivo dinámico
     */
    private function generarNombreArchivo($tipoDescarga, $empresaId = null)
    {
        $fecha = date('Y-m-d');
        $tipo = ($tipoDescarga === 'bruto') ? 'Registro_Bruto' : 'Registro_Completo';
        
        if ($empresaId) {
            $empresa = Empresa::find($empresaId);
            $nombreEmpresa = $empresa ? str_replace(' ', '_', $empresa->nombre) : 'Empresa_' . $empresaId;
            return "Historial_Asistencia_{$tipo}_{$nombreEmpresa}_{$fecha}.xlsx";
        }
        
        return "Historial_Asistencia_{$tipo}_Todas_las_Empresas_{$fecha}.xlsx";
    }
}