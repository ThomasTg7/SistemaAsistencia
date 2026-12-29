<?php

namespace App\Http\Controllers;

use App\Models\Ajustes;
use App\Models\Empresa;
use App\Models\Jornada;
use App\Models\Respaldo;
use App\Models\Trabajador;
use App\Models\Turno;
use App\Models\Usuario;
use App\Support\Actividad;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ConfiguracionController extends Controller
{
    public function logo()
    {
        $logo = Ajustes::actual()->logo;
        abort_unless($logo && basename($logo) === $logo, 404);

        return Storage::disk('local')->response('identidad/'.$logo, null, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function guardar(Request $request)
    {
        $datos = $request->validate([
            'nombre' => 'required|string|max:80',
            'logo' => 'bail|nullable|image|mimes:png,jpg,jpeg,webp|max:2048|dimensions:max_width=3000,max_height=3000',
            'duracion_sesion' => 'required|integer|in:240,480,720,1440',
            'recordarme' => 'sometimes|boolean',
            'restablecer_logo' => 'sometimes|boolean',
        ], ['logo.*' => 'Usa una imagen PNG, JPG o WEBP de hasta 2 MB y 3000 × 3000 píxeles.']);
        $archivo = $request->file('logo');
        if ($archivo && ! $archivo->store('identidad', 'local')) {
            return back()->withErrors(['logo' => 'No se pudo guardar la imagen.'])->withInput();
        }
        $anterior = DB::transaction(function () use ($archivo, $request, $datos) {
            $ajustes = Ajustes::lockForUpdate()->find(1) ?? new Ajustes;
            $logo = $ajustes->logo;
            $ajustes->nombre = trim($datos['nombre']);
            $ajustes->duracion_sesion = $datos['duracion_sesion'];
            $ajustes->recordarme = $request->boolean('recordarme');
            $ajustes->logo = $archivo?->hashName() ?? ($request->boolean('restablecer_logo') ? null : $logo);
            $ajustes->save();
            Actividad::registrar('Configuración guardada', $ajustes, ['campos' => array_keys($ajustes->getChanges())]);

            return $logo !== $ajustes->logo ? $logo : null;
        });
        if ($anterior && basename($anterior) === $anterior) {
            Storage::disk('local')->delete('identidad/'.$anterior);
        }

        return back()->with('aviso', 'Se guardó la configuración.');
    }

    public function ayuda(Request $request)
    {
        $pasos = [];
        if ($request->user()->can('administrar')) {
            $pasos = [
                ['Acceso de Administración', 'cuenta', true],
                ['Nombre y logotipo', 'ajustes', Ajustes::whereNotNull('nombre')->exists()],
                ['Crear una empresa', 'configuracion.turnos.index', Empresa::where('is_active', true)->exists()],
                ['Revisar los turnos Día y Noche', 'configuracion.turnos.index', Turno::where('activo', true)->exists()],
                ['Agregar o importar personas', 'trabajadores.index', Trabajador::activos()->exists()],
                ['Descargar o imprimir credenciales', 'trabajadores.index', DB::table('actividad')->whereIn('accion', ['personas.credenciales.imprimir', 'personas.credenciales.descargar'])->exists()],
                ['Crear coordinadores', 'usuarios.index', Usuario::where('activo', true)->whereHas('rol', fn ($q) => $q->where('clave', 'coordinador'))->exists()],
                ['Comprobar el respaldo', 'respaldos.index', Respaldo::where('estado', Respaldo::VERIFICADO)->exists()],
            ];
        }

        return view('ayuda', compact('pasos'));
    }

    public function finalizar()
    {
        $ajustes = Ajustes::actual();
        $ajustes->guia_completada = true;
        $ajustes->save();

        return redirect()->route('inicio');
    }

    public function actividad(Request $request)
    {
        $filtros = $request->validate([
            'usuario' => 'nullable|string|max:50', 'accion' => 'nullable|string|max:120',
            'empresa_id' => 'nullable|integer', 'fecha' => 'nullable|date_format:Y-m-d',
            'buscar' => 'nullable|string|max:80',
        ]);
        $consulta = DB::table('actividad');
        foreach (['usuario', 'accion', 'empresa_id'] as $campo) {
            if ($request->filled($campo)) {
                $consulta->where($campo, $filtros[$campo]);
            }
        }
        if ($request->filled('fecha')) {
            $dia = CarbonImmutable::parse($filtros['fecha'].' 12:00', 'America/Santiago');
            $consulta->where('fecha', '>=', $dia->startOfDay()->utc())->where('fecha', '<', $dia->addDay()->startOfDay()->utc());
        }
        if ($request->filled('buscar')) {
            $texto = '%'.$filtros['buscar'].'%';
            $consulta->where(fn ($q) => $q->where('referencia', 'like', $texto)->orWhere('recurso', 'like', $texto)
                ->orWhere('accion', 'like', $texto)->orWhere('usuario', 'like', $texto));
        }

        $filas = $consulta->orderByDesc('id')->paginate(30)->withQueryString();
        $referencias = $filas->getCollection()->where('recurso', 'Jornada')->pluck('referencia');
        $jornadas = Jornada::with(['marcas', 'correcciones'])->whereKey($referencias->all())->get()->keyBy('id');

        return view('actividad', [
            'filas' => $filas,
            'jornadas' => $jornadas,
            'acciones' => DB::table('actividad')->distinct()->orderBy('accion')->pluck('accion'),
            'usuarios' => DB::table('actividad')->distinct()->whereNotNull('usuario')->orderBy('usuario')->pluck('usuario'),
            'empresas' => Empresa::orderBy('nombre')->pluck('nombre', 'id'),
        ]);
    }

    public function temporada(Request $request)
    {
        $datos = $request->validate([
            'nombre' => 'required|string|max:60|unique:temporadas,nombre',
            'desde' => 'required|date_format:Y-m-d',
            'hasta' => 'required|date_format:Y-m-d|after_or_equal:desde',
        ]);
        $id = DB::transaction(function () use ($datos) {
            $id = DB::table('temporadas')->insertGetId($datos);
            Actividad::registrar('Temporada guardada', null, $datos);

            return $id;
        });

        return redirect()->route('historial.index', ['temporada' => $id]);
    }
}
