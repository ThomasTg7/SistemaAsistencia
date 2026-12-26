<?php

namespace App\Http\Controllers\Accesos;

use App\Http\Controllers\Controller;
use App\Models\Rol;
use App\Support\Actividad;
use App\Support\AdministracionAccesos;
use App\Support\CatalogoPermisos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RolController extends Controller
{
    public function index(): View
    {
        $roles = Rol::withCount('usuarios')->orderByDesc('de_sistema')->orderBy('nombre')->get();

        return view('accesos.roles', compact('roles'));
    }

    public function create(Request $request): View
    {
        $origen = $request->filled('duplicar') ? Rol::findOrFail($request->integer('duplicar')) : null;

        return view('accesos.rol-form', [
            'rol' => new Rol, 'origen' => $origen, 'permisos' => $origen?->permisos() ?? [], 'afectadas' => collect(),
        ]);
    }

    public function edit(Rol $rol): View
    {
        return view('accesos.rol-form', [
            'rol' => $rol, 'origen' => null, 'permisos' => $rol->permisos(),
            'afectadas' => $rol->usuarios()->orderBy('nombre')->get(['usuario', 'nombre', 'activo']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        AdministracionAccesos::transaccion($request->user(), function () use ($request): void {
            $datos = $this->validar($request);
            $rol = Rol::create($datos);
            $rol->reemplazarPermisos($datos['permisos']);
            Actividad::registrar('rol.crear', $rol, ['permisos' => $rol->permisos()]);
        });

        return redirect()->route('roles.index')->with('estado', 'Rol creado.');
    }

    public function update(Request $request, Rol $rol): RedirectResponse
    {
        abort_if($rol->de_sistema, 403);

        AdministracionAccesos::transaccion($request->user(), function () use ($request, $rol): void {
            $rol = Rol::whereKey($rol->id)->lockForUpdate()->firstOrFail();
            $datos = $this->validar($request, $rol);
            $antes = $this->resumen($rol);
            $rol->update($datos);
            $rol->reemplazarPermisos($datos['permisos']);
            Actividad::registrar('rol.editar', $rol, ['antes' => $antes, 'despues' => $this->resumen($rol)]);
        });

        return redirect()->route('roles.index')->with('estado', 'Rol actualizado.');
    }

    public function destroy(Request $request, Rol $rol): RedirectResponse
    {
        abort_if($rol->de_sistema, 403);

        AdministracionAccesos::transaccion($request->user(), function () use ($rol): void {
            $rol = Rol::whereKey($rol->id)->lockForUpdate()->firstOrFail();
            if ($rol->usuarios()->exists()) {
                throw ValidationException::withMessages(['rol' => 'Reasigna todas las cuentas que usan este rol, incluidas las inactivas.']);
            }

            Actividad::registrar('rol.eliminar', $rol, $this->resumen($rol));
            $rol->delete();
        });

        return redirect()->route('roles.index')->with('estado', 'Rol eliminado.');
    }

    private function validar(Request $request, ?Rol $rol = null): array
    {
        if (is_string($request->input('nombre'))) {
            $request->merge(['nombre' => Str::squish($request->input('nombre'))]);
        }
        $datos = $request->validate([
            'nombre' => ['bail', 'required', 'string', 'max:80', function ($atributo, $nombre, $fallar) use ($rol): void {
                $repetido = Rol::where('nombre_normalizado', Str::lower($nombre))
                    ->when($rol, fn ($query) => $query->whereKeyNot($rol->id))->exists();
                if ($repetido) {
                    $fallar('Ya existe un rol con ese nombre.');
                }
            }],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'permisos' => ['required', 'array', 'min:1'],
            'permisos.*' => ['required', 'string', 'distinct', Rule::in(CatalogoPermisos::claves())],
            'confirmar_cambios' => $rol ? ['accepted'] : ['nullable'],
        ], [
            'nombre.required' => 'Escribe un nombre.',
            'permisos.required' => 'Selecciona al menos una acción.',
            'permisos.*.in' => 'Selecciona una acción del catálogo.',
            'confirmar_cambios.accepted' => 'Confirma los cambios del rol.',
        ]);

        $acciones = CatalogoPermisos::acciones();
        foreach ($datos['permisos'] as $permiso) {
            $faltan = array_diff(CatalogoPermisos::REQUISITOS[$permiso] ?? [], $datos['permisos']);
            if ($faltan !== []) {
                $requisitos = implode(', ', array_map(fn ($clave) => $acciones[$clave][0], $faltan));
                throw ValidationException::withMessages(['permisos' => $acciones[$permiso][0].' requiere '.$requisitos.'.']);
            }
        }

        return $datos;
    }

    private function resumen(Rol $rol): array
    {
        return ['nombre' => $rol->nombre, 'descripcion' => $rol->descripcion, 'permisos' => $rol->permisos()];
    }
}
