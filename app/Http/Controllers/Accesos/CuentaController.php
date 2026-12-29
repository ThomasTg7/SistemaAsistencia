<?php

namespace App\Http\Controllers\Accesos;

use App\Http\Controllers\Controller;
use App\Models\ScheduledReportConfig;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CuentaController extends Controller
{
    public function index(Request $request): View
    {
        // Recién confirmado el correo de recuperación, se ofrece usarlo también para la asistencia.
        $envio = $request->session()->get('ofrecer_correo_envio') && $request->user()->can('administrar')
            ? ScheduledReportConfig::actual() : null;

        return view('cuenta', ['envio' => $envio?->correo === $request->user()->email ? null : $envio]);
    }
}
