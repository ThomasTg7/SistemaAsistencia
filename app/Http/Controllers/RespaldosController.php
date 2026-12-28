<?php

namespace App\Http\Controllers;

use App\Models\Respaldo;
use App\Respaldos\ArchivoRespaldo;
use App\Respaldos\FalloRespaldo;
use App\Respaldos\GestionRespaldos;
use App\Support\Actividad;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class RespaldosController extends Controller
{
    public function __construct(private GestionRespaldos $respaldos) {}

    public function index(): View
    {
        return view('respaldos.index', [
            ...$this->respaldos->estado(),
            'historial' => Respaldo::latest('id')->paginate(15),
            'retencion' => $this->respaldos->retencion(),
        ]);
    }

    public function crear(): RedirectResponse
    {
        try {
            $respaldo = $this->respaldos->crear();
        } catch (FalloRespaldo $e) {
            return to_route('respaldos.index')->withErrors(['respaldo' => $e->getMessage()]);
        }

        if ($respaldo->estado !== Respaldo::VERIFICADO) {
            return to_route('respaldos.index')->withErrors(['respaldo' => $respaldo->motivo]);
        }

        return to_route('respaldos.index')->with('estado_respaldo',
            $respaldo->disco_replica ? 'Copia local y réplica verificadas.' : 'Copia local verificada.');
    }

    public function retencion(Request $request): RedirectResponse
    {
        $datos = $request->validate(['retencion' => ['required', 'integer', 'between:1,365']], [
            'retencion.*' => 'Indica una cantidad de copias entre 1 y 365.',
        ]);
        $this->respaldos->cambiarRetencion((int) $datos['retencion']);

        return to_route('respaldos.index')->with('estado_respaldo', 'Conservación actualizada.');
    }

    public function descargar(Request $request, Respaldo $respaldo, ArchivoRespaldo $archivo): StreamedResponse|RedirectResponse
    {
        abort_unless($respaldo->estado === Respaldo::VERIFICADO, 404);

        $request->validate(['current_password' => ['required', 'string', 'current_password']], [
            'current_password.*' => 'Ingresa tu contraseña actual para descargar la copia.',
        ]);

        try {
            $flujo = $this->respaldos->abrir($respaldo);
            $flujo = $archivo->paraDescarga($flujo);
        } catch (FalloRespaldo $e) {
            return to_route('respaldos.index')->withErrors(['respaldo' => $e->getMessage()]);
        }
        Actividad::registrar('respaldos.descargado', $respaldo);

        return response()->streamDownload(function () use ($flujo) {
            try {
                fpassthru($flujo);
            } finally {
                fclose($flujo);
            }
        }, $respaldo->archivo, [
            'Content-Type' => 'application/zip',
            'Content-Length' => (string) fstat($flujo)['size'],
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
