<?php

namespace App\Http\Controllers\Accesos;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\Rol;
use App\Models\Usuario;
use App\Support\AccesoCuenta;
use App\Support\Actividad;
use App\Support\AdministracionAccesos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UsuarioController extends Controller
{
    public function index(Request $request): View
    {
        $busqueda = $request->string('q')->trim()->limit(100, '')->value();
        $estado = $request->string('estado', 'activas')->value();
        $cuentas = Usuario::with(['rol', 'empresas'])
            ->when($busqueda !== '', function ($query) use ($busqueda) {
                $query->where(fn ($query) => $query->where('nombre', 'like', '%'.$busqueda.'%')
                    ->orWhere('usuario', 'like', '%'.$busqueda.'%'));
            })
            ->when(in_array($estado, ['activas', 'inactivas'], true), fn ($query) => $query->where('activo', $estado === 'activas'))
            ->orderBy('nombre')->orderBy('usuario')->paginate(20)->withQueryString();

        return view('accesos.usuarios', compact('cuentas', 'busqueda', 'estado'));
    }

    public function create(): View
    {
        return $this->formulario(new Usuario);
    }

    public function edit(Request $request): View
    {
        return $this->formulario(Usuario::findOrFail($request->string('usuario')->value()));
    }

    public function store(Request $request): Response
    {
        [$cuenta, $clave] = AdministracionAccesos::transaccion($request->user(), function () use ($request): array {
            $datos = $this->validar($request);
            $rol = Rol::findOrFail($datos['rol_id']);
            $cuenta = new Usuario(['usuario' => $datos['usuario'], 'nombre' => $datos['nombre']]);
            $clave = AccesoCuenta::emitirTemporal($cuenta);
            $this->guardar($cuenta, $rol, $datos);
            Actividad::registrar('usuario.crear', $cuenta, $this->acceso($cuenta));

            return [$cuenta, $clave];
        });

        return $this->mostrarTemporal($cuenta, $clave);
    }

    public function update(Request $request): RedirectResponse
    {
        AdministracionAccesos::transaccion($request->user(), function (Rol $admin) use ($request): void {
            $datos = $this->validar($request, editando: true);
            $cuenta = Usuario::whereKey($datos['usuario'])->lockForUpdate()->firstOrFail();
            $rol = Rol::findOrFail($datos['rol_id']);
            if ($cuenta->is($request->user()) && $cuenta->rol_id !== $rol->id) {
                throw ValidationException::withMessages(['rol_id' => 'Tu rol solo lo puede cambiar otra cuenta de Administración.']);
            }
            if ($cuenta->rol_id === $admin->id && ! $rol->esAdministracion()) {
                $this->protegerUltimaAdministracion($cuenta, $admin);
            }

            $antes = $this->acceso($cuenta);
            $this->guardar($cuenta, $rol, $datos);
            Actividad::registrar('usuario.editar', $cuenta, ['antes' => $antes, 'despues' => $this->acceso($cuenta)]);
        });

        return redirect()->route('usuarios.index')->with('estado', 'Cuenta actualizada.');
    }

    public function estado(Request $request): RedirectResponse
    {
        $datos = $request->validate(['usuario' => ['required', 'string', 'max:50'], 'activo' => ['required', 'boolean']]);
        $activo = $request->boolean('activo');

        AdministracionAccesos::transaccion($request->user(), function (Rol $admin) use ($request, $datos, $activo): void {
            $cuenta = Usuario::whereKey($datos['usuario'])->lockForUpdate()->firstOrFail();
            if ($cuenta->activo === $activo) {
                return;
            }
            if (! $activo) {
                if ($cuenta->is($request->user())) {
                    throw ValidationException::withMessages(['cuenta' => 'Tu cuenta solo la puede desactivar otra cuenta de Administración.']);
                }
                $this->protegerUltimaAdministracion($cuenta, $admin);
                if ($cuenta->requiere_cambio_clave) {
                    $cuenta->clave_temporal_usada_at = now();
                }
                AccesoCuenta::revocar($cuenta);
            }

            $cuenta->activo = $activo;
            $cuenta->save();
            Actividad::registrar($activo ? 'usuario.reactivar' : 'usuario.desactivar', $cuenta);
        });

        return back()->with('estado', $activo ? 'Cuenta reactivada.' : 'Cuenta desactivada.');
    }

    public function restablecer(Request $request): Response
    {
        $datos = $request->validate(['usuario' => ['required', 'string', 'max:50']]);
        [$cuenta, $clave] = AdministracionAccesos::transaccion($request->user(), function () use ($request, $datos): array {
            $cuenta = Usuario::whereKey($datos['usuario'])->lockForUpdate()->firstOrFail();
            if ($cuenta->is($request->user()) || ! $cuenta->activo) {
                throw ValidationException::withMessages(['cuenta' => 'Usa Mi cuenta para cambiar tu contraseña. Para restablecer otra cuenta, debe estar activa.']);
            }
            $clave = AccesoCuenta::emitirTemporal($cuenta);
            $cuenta->save();
            Actividad::registrar('usuario.restablecer', $cuenta);

            return [$cuenta, $clave];
        });

        return $this->mostrarTemporal($cuenta, $clave);
    }

    public function cerrarSesiones(Request $request): RedirectResponse
    {
        $datos = $request->validate(['usuario' => ['required', 'string', 'max:50']]);
        $cuenta = AdministracionAccesos::transaccion($request->user(), function () use ($datos): Usuario {
            $cuenta = Usuario::whereKey($datos['usuario'])->lockForUpdate()->firstOrFail();
            AccesoCuenta::revocar($cuenta);
            $cuenta->save();
            Actividad::registrar('usuario.cerrar_sesiones', $cuenta);

            return $cuenta;
        });

        if ($cuenta->is($request->user())) {
            AccesoCuenta::cerrar($request);

            return redirect()->route('login')->with('estado', 'Se cerraron las sesiones de tu cuenta.');
        }

        return back()->with('estado', 'Sesiones cerradas.');
    }

    private function mostrarTemporal(Usuario $cuenta, #[\SensitiveParameter] string $clave): Response
    {
        return response()->view('accesos.clave-temporal', compact('cuenta', 'clave'))
            ->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }

    private function formulario(Usuario $cuenta): View
    {
        return view('accesos.usuario-form', [
            'cuenta' => $cuenta,
            'roles' => Rol::orderByDesc('de_sistema')->orderBy('nombre')->get(),
            'empresas' => Empresa::orderBy('nombre')->get(),
            'coordinadorId' => Rol::where('clave', Rol::COORDINADOR)->value('id'),
        ]);
    }

    private function validar(Request $request, bool $editando = false): array
    {
        $datos = $request->validate([
            'usuario' => $editando ? ['required', 'string', 'max:50'] : AdministracionAccesos::usuarioNuevo(),
            'nombre' => AdministracionAccesos::nombre(),
            'rol_id' => ['required', 'integer', Rule::exists('roles', 'id')],
            'alcance' => ['required', Rule::in(['todas', 'seleccionadas'])],
            'empresas' => ['nullable', 'array', 'required_if:alcance,seleccionadas'],
            'empresas.*' => ['integer', 'distinct', Rule::exists('empresas', 'id')],
        ], AdministracionAccesos::mensajes() + [
            'rol_id.exists' => 'Selecciona un rol disponible.',
            'empresas.required_if' => 'Selecciona al menos una empresa.',
        ]);

        $rol = Rol::findOrFail($datos['rol_id']);
        $eraAdmin = $editando && Usuario::find($datos['usuario'])?->isAdmin();
        if ($rol->esAdministracion()) {
            $request->validate([
                'alcance' => [Rule::in(['todas'])],
                'confirmar_administracion' => $eraAdmin ? ['nullable'] : ['accepted'],
            ], [
                'alcance.in' => 'Administración debe tener acceso a todas las empresas.',
                'confirmar_administracion.accepted' => 'Confirma el acceso de Administración.',
            ]);
        }

        return $datos;
    }

    private function guardar(Usuario $cuenta, Rol $rol, array $datos): void
    {
        $cuenta->nombre = $datos['nombre'];
        $cuenta->asignarRol($rol);
        $cuenta->todas_las_empresas = $datos['alcance'] === 'todas';
        $cuenta->save();
        $cuenta->empresas()->sync($cuenta->todas_las_empresas ? [] : $datos['empresas']);
    }

    private function acceso(Usuario $cuenta): array
    {
        return ['rol' => $cuenta->rol->clave, 'empresas' => $cuenta->empresasPermitidas()];
    }

    private function protegerUltimaAdministracion(Usuario $cuenta, Rol $admin): void
    {
        if ($cuenta->activo && $cuenta->rol_id === $admin->id
            && ! Usuario::where('rol_id', $admin->id)->where('activo', true)
                ->whereKeyNot($cuenta->usuario)->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['cuenta' => 'Debe quedar al menos una cuenta activa de Administración.']);
        }
    }
}
