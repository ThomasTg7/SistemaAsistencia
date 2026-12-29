<?php

namespace App\Http\Controllers;

use App\Models\Trabajador;
use App\Personas\ImportarPersonas;
use App\Personas\OperarPersonas;
use App\Personas\PlantillaPersonas;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

    public function importar(Request $request, ImportarPersonas $importar, PlantillaPersonas $plantilla): JsonResponse|StreamedResponse
    {
        $request->validate([
            'confirmar' => 'boolean',
            'reactivar' => 'boolean',
            'editable' => 'boolean',
            'descargar' => 'boolean',
        ]);
        if ($request->has('filas')) {
            $datos = $request->validate(['filas' => 'required|array|max:'.ImportarPersonas::MAXIMO]);
            $filas = $importar->preparar($datos['filas']);
            $resultado = $importar->evaluar($filas);
            if ($request->boolean('descargar')) {
                $escritor = new Xlsx($plantilla->corregida($filas, $resultado['revision']));
                $escritor->setPreCalculateFormulas(false);

                return response()->streamDownload(fn () => $escritor->save('php://output'), 'Personas_corregidas.xlsx', [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'Cache-Control' => 'no-store',
                ]);
            }
            if ($request->boolean('confirmar')) {
                $estado = $request->boolean('reactivar') ? 'reingreso' : 'nueva';
                $seleccion = array_keys(array_filter($resultado['revision'], fn ($fila) => $fila['estado'] === $estado));
                if ($seleccion !== $request->input('seleccion')) {
                    return response()->json(['message' => 'Cambió la selección. Vuelve a revisar las filas antes de confirmar.'], 409);
                }
            }
        } else {
            $request->validate(['archivo' => 'required|file|max:5120|extensions:xlsx,xls'],
                ['archivo.*' => 'Elige un archivo Excel (.xlsx) de hasta 5 MB.']);
            $resultado = $importar->leer($request->file('archivo')->getRealPath(), $request->boolean('editable'));
        }

        if (! $request->boolean('confirmar')) {
            return response()->json([
                'inactivas' => array_map(fn (array $p) => $p['nombre'].' · '.$p['fecha_ingreso'], $resultado['inactivas']),
                'nuevas' => array_map(fn (array $p) => "{$p['nombres']} {$p['apellidos']}", $resultado['nuevas']),
            ] + $resultado);
        }

        if ($request->boolean('reactivar')) {
            abort_unless($request->user()->can('personas.estado'), 403);
            $inactivas = collect($resultado['inactivas'])->sortBy('id');
            if ($inactivas->isEmpty()) {
                return response()->json(['message' => 'No hay reingresos pendientes.'], 422);
            }
            DB::transaction(function () use ($inactivas) {
                foreach ($inactivas as $registro) {
                    $persona = Trabajador::where('activo', false)->where('empresa_id', $registro['empresa_id'])
                        ->where('turno_id', $registro['turno_id'])->lockForUpdate()->findOrFail($registro['id']);
                    OperarPersonas::reactivar($persona, $registro['fecha_ingreso']);
                }
            });

            return response()->json(['message' => 'Reingresos confirmados: '.$inactivas->count().'.']);
        }

        $total = count($resultado['nuevas']);
        if ($total === 0) {
            return response()->json(['message' => 'No hay personas nuevas para agregar.'], 422);
        }
        try {
            $importar->guardar($resultado['nuevas']);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['message' => 'Una ficha ya existe. Revisa los RUT con Administración. No se agregó ninguna fila.'], 409);
        }

        return response()->json(['message' => $total === 1 ? 'Se agregó 1 persona.' : "Se agregaron $total personas."], 201);
    }
}
