<?php

namespace App\Http\Controllers;

use App\Personas\ImportarPersonas;
use App\Personas\PlantillaPersonas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Carga de personas por Excel: plantilla, revisión y confirmación. */
class ImportarPersonasController extends Controller
{
    public function plantilla(PlantillaPersonas $plantilla): StreamedResponse
    {
        $escritor = new Xlsx($plantilla->excel());

        return response()->streamDownload(fn () => $escritor->save('php://output'), 'Plantilla_personas.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** Sin "confirmar" solo informa qué pasaría. Con "confirmar" vuelve a leer el archivo y guarda las filas correctas. */
    public function importar(Request $request, ImportarPersonas $importar): JsonResponse
    {
        $request->validate([
            'archivo' => 'required|file|max:5120|extensions:xlsx,xls',
            'confirmar' => 'boolean',
        ], ['archivo.*' => 'Elige un archivo Excel (.xlsx) de hasta 5 MB.']);

        $resultado = $importar->leer($request->file('archivo')->getRealPath());

        if (! $request->boolean('confirmar')) {
            return response()->json([
                'nuevas' => array_map(fn (array $p) => "{$p['nombres']} {$p['apellidos']}", $resultado['nuevas']),
            ] + $resultado);
        }

        $total = count($resultado['nuevas']);
        if ($total === 0) {
            return response()->json(['message' => 'No hay personas nuevas para agregar.'], 422);
        }
        $importar->guardar($resultado['nuevas']);
        Log::info('Personas cargadas por Excel', ['usuario' => $request->user()->usuario, 'total' => $total]);

        return response()->json(['message' => $total === 1 ? 'Se agregó 1 persona.' : "Se agregaron $total personas."], 201);
    }
}
