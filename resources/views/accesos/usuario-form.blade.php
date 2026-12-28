@extends('layouts.app')
@section('titulo', $cuenta->exists ? 'Editar cuenta' : 'Crear cuenta')
@include('accesos.estilos')

@section('contenido')
<div class="accesos-pagina accesos-pagina-form">
    <div class="tope"><h1>{{ $cuenta->exists ? 'Editar cuenta' : 'Crear cuenta' }}</h1><a class="b claro" href="{{ route('usuarios.index') }}">Volver a Cuentas</a></div>
    @include('accesos.mensajes')
    <form method="POST" action="{{ route($cuenta->exists ? 'usuarios.update' : 'usuarios.store') }}" class="accesos-form" id="accesos-usuario">
        @csrf
        @if($cuenta->exists) @method('PUT') @endif
        <div class="accesos-cuadricula">
            <section class="accesos-panel campos" aria-labelledby="accesos-datos-cuenta">
                <h2 id="accesos-datos-cuenta">Datos de la cuenta</h2>
                @if($cuenta->exists)
                    <input type="hidden" name="usuario" value="{{ $cuenta->usuario }}">
                    <p class="accesos-dato"><strong>Usuario</strong><span>{{ $cuenta->usuario }}</span></p>
                @else
                    <label>Usuario <input type="text" name="usuario" required value="{{ old('usuario') }}" maxlength="50" autocomplete="off" autocapitalize="none"></label>
                @endif
                <label>Nombre <input type="text" name="nombre" required value="{{ old('nombre', $cuenta->nombre) }}" maxlength="100"></label>
                @if($cuenta->is(auth()->user()))
                    <input type="hidden" name="rol_id" value="{{ $cuenta->rol_id }}">
                    <p class="accesos-dato"><strong>Rol</strong><span>{{ $cuenta->rol->nombre }}</span></p>
                @else
                    <label>Rol
                        <select name="rol_id" required>
                            @foreach($roles as $rol)
                                <option value="{{ $rol->id }}" data-administracion="{{ (int) $rol->esAdministracion() }}" @selected(old('rol_id', $cuenta->rol_id ?? $coordinadorId) == $rol->id)>{{ $rol->nombre }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                @unless($cuenta->isAdmin())
                    <label class="accesos-casilla" data-confirmacion-admin>
                        <input type="checkbox" name="confirmar_administracion" value="1" @checked(old('confirmar_administracion'))>
                        Confirmo conceder acceso de Administración a esta cuenta.
                    </label>
                @endunless
            </section>

            <div class="accesos-panel">
                <fieldset>
                    <legend>Alcance de empresas</legend>
                    <label class="accesos-casilla"><input type="radio" name="alcance" value="todas" @checked(old('alcance', $cuenta->todas_las_empresas ? 'todas' : 'seleccionadas') === 'todas')> Todas las empresas, incluidas las nuevas</label>
                    <label class="accesos-casilla"><input type="radio" name="alcance" value="seleccionadas" @checked(old('alcance', $cuenta->todas_las_empresas ? 'todas' : 'seleccionadas') === 'seleccionadas')> Solo las seleccionadas</label>
                    <div class="accesos-empresas" data-empresas>
                        @forelse($empresas as $empresa)
                            <label class="accesos-casilla"><input type="checkbox" name="empresas[]" value="{{ $empresa->id }}" @checked(in_array($empresa->id, (array) old('empresas', $cuenta->empresasPermitidas() ?? [])))> {{ $empresa->nombre }}{{ $empresa->is_active ? '' : ' (inactiva)' }}</label>
                        @empty
                            <p class="suave">Para limitar el acceso, crea una empresa primero.</p>
                        @endforelse
                    </div>
                </fieldset>
            </div>
        </div>

        <div class="accesos-pie-form">
            @unless($cuenta->exists)
                <p class="suave">Al crear la cuenta, verás una clave temporal para entregarla directamente a la persona.</p>
            @endunless
            <button class="b">{{ $cuenta->exists ? 'Guardar cambios' : 'Crear cuenta' }}</button>
        </div>
    </form>
    @if($cuenta->exists && $cuenta->activo)
        <section class="accesos-panel campos accesos-dispositivos" aria-labelledby="accesos-dispositivos">
            <h2 id="accesos-dispositivos">Acceso y dispositivos</h2>
            <div class="accesos-acciones">
                @unless($cuenta->is(auth()->user()))
                    <form method="POST" action="{{ route('usuarios.restablecer') }}" data-confirmar="¿Restablecer el acceso y cerrar todas las sesiones de esta cuenta?">
                        @csrf
                        <input type="hidden" name="usuario" value="{{ $cuenta->usuario }}">
                        <button class="b claro">Generar clave temporal</button>
                    </form>
                @endunless
                <form method="POST" action="{{ route('usuarios.cerrar-sesiones') }}" data-confirmar="¿Cerrar todas las sesiones de esta cuenta?">
                    @csrf
                    <input type="hidden" name="usuario" value="{{ $cuenta->usuario }}">
                    <button class="b claro">Cerrar sesiones</button>
                </form>
            </div>
        </section>
    @endif
</div>
@endsection

@push('scripts')<x-script nombre="accesos"/>@endpush
