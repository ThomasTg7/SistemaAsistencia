<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
// Quitar: use App\Models\ScheduledReportConfig; // Ya no necesitamos la configuración de BD
use App\Models\Empresa;
use App\Models\RegistroAsistencia;
use App\Models\Trabajador;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use App\Mail\ScheduledReportMail;
use Carbon\Carbon;

class SendScheduledReport extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:send-scheduled-report';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Genera el informe de asistencia completo (todas las empresas) y lo envía a un correo específico.';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        Log::info('Ejecutando comando app:send-scheduled-report...');

        // ✅ CORREO ACTUALIZADO
        $recipientEmail = "reportes@agroplusrm.cl"; // Correo correcto

        if (empty($recipientEmail) || !filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
             Log::error('El correo electrónico especificado en SendScheduledReport.php no es válido.');
             $this->error('El correo electrónico especificado en el comando no es válido.');
             return Command::FAILURE;
        }


        // --- Inicio de la lógica de generación y envío ---
        try {
            Log::info("Generando informe completo para enviar a {$recipientEmail}...");
            $this->info("Generando informe completo para enviar a {$recipientEmail}...");

            $spreadsheet = new Spreadsheet();
            $spreadsheet->removeSheetByIndex(0);

            // Generar las hojas (siempre completo, sin filtro de empresa_id -> null)
            $this->generarHojaResumen($spreadsheet, null);
            $this->generarHojasPorTrabajador($spreadsheet, null);
            $this->generarHojaBruto($spreadsheet, null);

            $spreadsheet->setActiveSheetIndex(0);

            // Crear nombre de archivo temporal
            $fecha = date('Y-m-d'); // Usar solo fecha para el nombre del adjunto
            // Usar un nombre de archivo más descriptivo para el correo diario
            $emailFileName = "Reporte_Asistencia_Completo_{$fecha}.xlsx";
            $tempFileName = "temp_reporte_completo_" . date('Y-m-d_H-i-s') . ".xlsx"; // Nombre único para archivo temporal
            $tempDirectory = storage_path('app/temp'); // Ruta al directorio
            $tempFilePath = $tempDirectory . '/' . $tempFileName; // Ruta completa al archivo

            // Asegurarse de que el directorio temporal exista CON LOS PERMISOS CORRECTOS
            if (!file_exists($tempDirectory)) {
                // Intentar crear el directorio recursivamente con permisos 0775
                if (!mkdir($tempDirectory, 0775, true)) {
                    $errorMsg = "No se pudo crear el directorio temporal: {$tempDirectory}";
                    Log::error($errorMsg);
                    $this->error($errorMsg);
                    return Command::FAILURE;
                }
                Log::info("Directorio temporal creado en: {$tempDirectory}");
                $this->info("Directorio temporal creado.");
            } elseif (!is_dir($tempDirectory) || !is_writable($tempDirectory)) {
                // Si existe pero no es directorio o no se puede escribir
                 $errorMsg = "El directorio temporal {$tempDirectory} existe pero no se puede escribir en él. Verifica los permisos (deben ser 775).";
                 Log::error($errorMsg);
                 $this->error($errorMsg);
                 return Command::FAILURE;
            }


            // Guardar el archivo Excel temporalmente
            $writer = new Xlsx($spreadsheet);
            $writer->save($tempFilePath); // <-- Aquí ocurría el error si 'temp' no existía o no tenía permisos
            Log::info("Archivo Excel temporal generado en: {$tempFilePath}");
            $this->info("Archivo Excel temporal generado.");

            // Enviar el correo con el archivo adjunto
            // Pasamos el nombre deseado para el adjunto al Mailable
            Mail::to($recipientEmail)->send(new ScheduledReportMail($tempFilePath, $emailFileName));
            Log::info("Correo enviado exitosamente a {$recipientEmail}.");
            $this->info("Correo enviado exitosamente.");

            // Eliminar el archivo temporal
            // Storage::delete('temp/' . $tempFileName); // Usar unlink para archivos fuera de los discos configurados
            if (file_exists($tempFilePath)) {
                 unlink($tempFilePath);
                 Log::info("Archivo Excel temporal eliminado.");
                 $this->info("Archivo Excel temporal eliminado.");
            }


            return Command::SUCCESS;

        } catch (\Exception $e) {
            Log::error("Error al generar o enviar el informe programado: " . $e->getMessage() . "\n" . $e->getTraceAsString());
            $this->error("Error: " . $e->getMessage());

            // Intentar eliminar el archivo temporal si existe y ocurrió un error
            if (isset($tempFilePath) && file_exists($tempFilePath)) {
                 unlink($tempFilePath);
                 Log::info("Archivo Excel temporal eliminado después de error.");
            }

            return Command::FAILURE;
        }
    }

    // ===================================================================
    // MÉTODOS PRIVADOS PARA GENERAR EXCEL (Sin cambios)
    // ===================================================================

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
             // Incluir trabajadores sin registros de asistencia en el resumen
            ->whereNotNull('t.rut') // Asegurar que tengamos trabajador
            ->groupBy('t.rut', 'e.nombre', 'anio', 'mes', 't.nombres', 't.apellidos', 't.turno')
            ->orderBy('t.nombres')->orderBy('anio')->orderBy('mes');


        if ($empresaId) { // Aunque aquí siempre será null
            $resumenQuery->where('t.empresa_id', $empresaId);
        }

         $resumen = $resumenQuery->get()->map(function($item) {
             // Formatear mes si existe
             if ($item->mes) {
                 // Usar Carbon para obtener el nombre del mes en español
                 $item->mes = Carbon::create()->month($item->mes)->locale('es')->monthName;
             } else if ($item->anio === null && $item->mes === null && ($item->Ingresos ?? 0) == 0 && ($item->Salidas ?? 0) == 0 && ($item->HorasExtras ?? 0) == 0) {
                 // Si no hay año, mes ni registros, mostrar año/mes como N/A
                  $item->anio = 'N/A';
                  $item->mes = 'N/A';
             }
             // Asegurar que Ingresos, Salidas, HorasExtras sean 0 si son null (trabajador sin registros)
            $item->Ingresos = $item->Ingresos ?? 0;
            $item->Salidas = $item->Salidas ?? 0;
            $item->HorasExtras = $item->HorasExtras ?? 0;

             return (array)$item;
         });


        if ($resumen->isNotEmpty()) {
            $summarySheet->fromArray($resumen->toArray(), NULL, 'A2');
        } else {
             $summarySheet->setCellValue('A2', 'No hay datos de asistencia para mostrar.');
        }
    }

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
            ->whereNotNull('ra.fecha') // Solo incluir días con algún registro
            ->groupBy('t.nombres', 't.apellidos', 't.rut', 'e.nombre', 'ra.fecha', 't.turno')
            ->orderBy('t.nombres')->orderBy('ra.fecha');

        if ($empresaId) { // Aunque aquí siempre será null
            $query->where('t.empresa_id', $empresaId);
        }

        $datos = $query->get()->map(function($item) {
             // Formatear fecha y horas si existen
             $item->fecha = $item->fecha ? Carbon::parse($item->fecha)->format('d/m/Y') : 'S/R';
             $item->ingreso = $item->ingreso ? Carbon::parse($item->ingreso)->format('H:i:s') : 'S/R';
             $item->salida = $item->salida ? Carbon::parse($item->salida)->format('H:i:s') : 'S/R';
             $item->horas_extras = $item->horas_extras ? Carbon::parse($item->horas_extras)->format('H:i:s') : 'S/R';
             return (array)$item;
         })->toArray();
        if (!empty($datos)) {
             $sheet->fromArray($datos, NULL, 'A2');
        } else {
            $sheet->setCellValue('A2', 'No hay registros de asistencia para mostrar.');
        }

    }

    private function generarHojasPorTrabajador($spreadsheet, $empresaId = null)
    {
        $query = DB::table('trabajadores as t')
            ->leftJoin('empresas as e', 't.empresa_id', '=', 'e.id')
            ->leftJoin('registro_asistencias as ra', 't.rut', '=', 'ra.rut');

        if ($empresaId) { // Aunque aquí siempre será null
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

         if ($registros->isEmpty()) {
             Log::warning('No se encontraron registros de asistencia para generar hojas por trabajador.');
             // Crear una hoja indicando que no hay datos
             $sheet = $spreadsheet->createSheet();
             $sheet->setTitle('Sin Datos');
             $sheet->setCellValue('A1', 'No se encontraron registros de asistencia para generar las hojas individuales.');
             return;
         }


        foreach ($registros as $rut => $asistencias) {
            $trabajador = $asistencias->first();
             // Evitar error si un trabajador no tiene registros válidos
             if (!$trabajador) continue;

            $sheet = $spreadsheet->createSheet();

            // Limpiar y acortar el nombre del trabajador para el título de la hoja
            $titulo = preg_replace('/[\\*\\/\\?\\[\\]:]/', '', $trabajador->nombres . ' ' . $trabajador->apellidos);
             // Excel tiene un límite de 31 caracteres para los nombres de hoja
            $sheet->setTitle(substr($titulo, 0, 31));

            $sheet->fromArray([['Empresa', 'RUT', 'Turno', 'Fecha Turno', 'H. Ingreso', 'H. Salida', 'H. Extras']], NULL, 'A1');
            foreach (['A'=>20,'B'=>15,'C'=>15,'D'=>20,'E'=>20,'F'=>20,'G'=>20] as $col => $w) {
                $sheet->getColumnDimension($col)->setWidth($w);
            }

            $rowData = $asistencias->map(function($asistencia) use ($trabajador, $rut) {
                // Asegurarse de que los datos existen o poner 'S/R' (Sin Registro)
                return [
                    $trabajador->empresa_nombre ?? 'N/A',
                    $rut,
                    $trabajador->turno ?? 'N/A',
                     // Formatear la fecha si existe
                     $asistencia->fecha ? Carbon::parse($asistencia->fecha)->format('d/m/Y') : 'S/R',
                     $asistencia->ingreso ? Carbon::parse($asistencia->ingreso)->format('H:i:s') : 'S/R',
                     $asistencia->salida ? Carbon::parse($asistencia->salida)->format('H:i:s') : 'S/R',
                     $asistencia->horas_extras ? Carbon::parse($asistencia->horas_extras)->format('H:i:s') : 'S/R'
                ];
            });
             if ($rowData->isNotEmpty()) {
                $sheet->fromArray($rowData->toArray(), NULL, "A2");
             } else {
                 $sheet->setCellValue('A2', 'No hay registros para este trabajador.');
             }
        }
    }
}

