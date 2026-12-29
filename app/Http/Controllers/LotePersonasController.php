<?php

namespace App\Http\Controllers;

use App\Asistencia\TurnoVigente;
use App\Personas\BajaOperativa;
use App\Personas\ConsultaPersonas;
use App\Personas\LotePersonas;
use App\Personas\ReglasPersona;
use App\Support\Actividad;
use App\Support\CodigoQr;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use ZipArchive;

class LotePersonasController extends Controller
{
    private const SESION = 'personas.lote_pendiente';

    public function vista(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'accion' => ['required', Rule::in(array_keys(LotePersonas::ACCIONES))],
            'seleccion' => 'required|in:marcados,todos',
            'ids' => 'exclude_unless:seleccion,marcados|required|array|min:1',
            'ids.*' => 'required|integer|min:1|distinct',
            'filtros' => 'exclude_unless:seleccion,todos|sometimes|array',
            'empresa_id' => 'exclude_unless:accion,trasladar|required|integer|min:1',
            'turno_id' => 'exclude_unless:accion,trasladar,turno_habitual,turno_fecha|required|integer|min:1',
            'fecha' => 'exclude_unless:accion,turno_fecha|required|date_format:Y-m-d|after_or_equal:'.TurnoVigente::hoy(),
            'fecha_ingreso' => ['exclude_unless:accion,reactivar', ...ReglasPersona::fechaIngreso('date_format:Y-m-d')],
        ]);
        $accion = $datos['accion'];
        abort_unless(isset(LotePersonas::accionesPermitidas()[$accion]), 403);
        $meta = Arr::only($datos, ['empresa_id', 'turno_id', 'fecha', 'fecha_ingreso']);
        if ($datos['seleccion'] === 'todos') {
            [$consulta] = ConsultaPersonas::filtrar($datos['filtros'] ?? [], mostrarEstados: false);
            $ids = $consulta->pluck('id')->all();
        } else {
            $ids = array_map('intval', $datos['ids']);
        }
        if ($ids === []) {
            throw ValidationException::withMessages(['ids' => 'La selección está vacía.']);
        }

        $personas = LotePersonas::personas($ids);
        $plan = LotePersonas::analizar($personas, $accion, $meta);
        $confirmacion = null;
        $request->session()->forget(self::SESION);
        if ($plan['conflictos'] === []) {
            $confirmacion = Str::random(48);
            $request->session()->put(self::SESION, [
                'token' => $confirmacion,
                'vence' => now()->addMinutes(10)->timestamp,
                'actor' => $request->user()->usuario,
                'accion' => $accion,
                'datos' => $meta,
                'ids' => $ids,
                'foto' => $plan['foto'],
            ]);
        }

        return response()->json([
            'confirmacion' => $confirmacion,
            'cantidad' => $personas->count(),
            'personas_sin_salida' => $accion === 'baja'
                ? BajaOperativa::jornadasAbiertas()->whereIn('trabajador_id', $ids)->distinct()->count('trabajador_id')
                : 0,
            'accion' => LotePersonas::ACCIONES[$accion][0],
            'cambios_futuros' => $plan['cambios_futuros'],
            'conflictos' => $plan['conflictos'],
        ]);
    }

    public function confirmar(Request $request): JsonResponse|Response
    {
        $datos = $request->validate(['confirmacion' => 'required|string|size:48']);
        $lote = $request->session()->get(self::SESION);
        if ($lote === null || $lote['vence'] < now()->timestamp
            || $lote['actor'] !== $request->user()->usuario || ! hash_equals($lote['token'], $datos['confirmacion'])) {
            throw ValidationException::withMessages(['confirmacion' => 'Vuelve a revisar el lote antes de confirmarlo.']);
        }
        $accion = $lote['accion'];
        abort_unless(isset(LotePersonas::accionesPermitidas()[$accion]), 403);
        $credenciales = in_array($accion, ['imprimir', 'descargar'], true);
        $personas = DB::transaction(function () use ($lote, $accion, $credenciales) {
            $personas = LotePersonas::personas($lote['ids'], bloquear: true);
            $plan = LotePersonas::analizar($personas, $accion, $lote['datos'], bloquear: true);
            if ($plan['conflictos'] !== [] || $plan['foto'] !== $lote['foto']) {
                throw new HttpResponseException(response()->json([
                    'message' => 'La selección cambió. Revisa los conflictos y vuelve a previsualizar.',
                    'conflictos' => $plan['conflictos'],
                ], 409));
            }
            if (! $credenciales) {
                LotePersonas::aplicar($personas, $lote);
            }

            return $personas;
        }, 3);
        $request->session()->forget(self::SESION);

        return match ($accion) {
            'imprimir' => $this->imprimir($personas),
            'descargar' => $this->descargar($personas),
            default => response()->json(['message' => 'Cambios aplicados a '.trans_choice('{1} 1 persona|[2,*] :count personas', $personas->count()).'.']),
        };
    }

    private function imprimir(Collection $personas): Response
    {
        $respuesta = response()->view('personas.credenciales', compact('personas'), 200, ['Cache-Control' => 'private, no-store']);
        $this->registrarCredenciales($personas, 'imprimir');

        return $respuesta;
    }

    private function descargar(Collection $personas): Response
    {
        $ruta = tempnam(sys_get_temp_dir(), 'asistencia-qr-');
        if ($ruta === false) {
            throw new RuntimeException('No se pudo preparar el archivo de credenciales.');
        }

        try {
            $zip = new ZipArchive;
            if ($zip->open($ruta, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('No se pudo abrir el archivo de credenciales.');
            }
            try {
                foreach ($personas as $persona) {
                    $nombre = Str::slug($persona->nombre_completo);
                    if (! $zip->addFromString("{$persona->id}-{$nombre}.png", CodigoQr::png($persona->rut))) {
                        throw new RuntimeException('No se pudo agregar una credencial al archivo.');
                    }
                }
            } finally {
                if (! $zip->close()) {
                    throw new RuntimeException('No se pudo completar el archivo de credenciales.');
                }
            }

            $contenido = file_get_contents($ruta);
            if ($contenido === false) {
                throw new RuntimeException('No se pudo leer el archivo de credenciales.');
            }
            $this->registrarCredenciales($personas, 'descargar');

            return response($contenido, 200, [
                'Content-Type' => 'application/zip',
                'Content-Disposition' => 'attachment; filename="credenciales-qr.zip"',
                'Cache-Control' => 'private, no-store',
            ]);
        } finally {
            unlink($ruta);
        }
    }

    private function registrarCredenciales(Collection $personas, string $accion): void
    {
        $empresas = $personas->pluck('empresa_id')->unique();
        Actividad::registrar("personas.credenciales.{$accion}", datos: ['cantidad' => $personas->count()],
            empresaId: $empresas->count() === 1 ? $empresas->first() : null);
    }
}
