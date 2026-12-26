@extends('layouts.app')
@section('titulo', $cuenta->exists ? 'Editar cuenta' : 'Crear cuenta')
@include('accesos.estilos')

@section('contenido')
    <div class="tope"><h1>{{ $cuenta->exists ? 'Editar cuenta' : 'Crear cuenta' }}</h1><a class="b claro" href="{{ route('usuarios.index') }}">Volver a Cuentas</a></div>
    <div class="hoja-simple accesos-hoja">
        @include('accesos.mensajes')
        <form method="POST" action="{{ route($cuenta->exists ? 'usuarios.update' : 'usuarios.store') }}" class="campos accesos-form" id="accesos-usuario">
            @csrf
            @if($cuenta->exists)
                @method('PUT')
                <input type="hidden" name="usuario" value="{{ $cuenta->usuario }}">
                <p><strong>Usuario</strong> {{ $cuenta->usuario }}</p>
            @else
                <label>Usuario <input type="text" name="usuario" required value="{{ old('usuario') }}" maxlength="50" autocomplete="off" autocapitalize="none"></label>
            @endif
            <label>Nombre <input type="text" name="nombre" required value="{{ old('nombre', $cuenta->nombre) }}" maxlength="100"></label>
            @if($cuenta->is(auth()->user()))
                <input type="hidden" name="rol_id" value="{{ $cuenta->rol_id }}">
                <p><strong>Rol</strong> {{ $cuenta->rol->nombre }}</p>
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

            <fieldset>
                <legend>Alcance de empresas</legend>
                <label class="accesos-casilla"><input type="radio" name="alcance" value="todas" @checked(old('alcance', $cuenta->todas_las_empresas ? 'todas' : 'seleccionadas') === 'todas')> Todas las empresas, incluidas las nuevas</label>
                <label class="accesos-casilla"><input type="radio" name="alcance" value="seleccionadas" @checked(old('alcance', $cuenta->todas_las_empresas ? 'todas' : 'seleccionadas') === 'seleccionadas')> Solo las seleccionadas</label>
                <div data-empresas>
                    @forelse($empresas as $empresa)
                        <label class="accesos-casilla"><input type="checkbox" name="empresas[]" value="{{ $empresa->id }}" @checked(in_array($empresa->id, (array) old('empresas', $cuenta->empresasPermitidas() ?? [])))> {{ $empresa->nombre }}{{ $empresa->is_active ? '' : ' (inactiva)' }}</label>
                    @empty
                        <p>Para limitar el acceso, crea una empresa primero.</p>
                    @endforelse
                </div>
            </fieldset>

            @unless($cuenta->exists)
                <p>Al crear la cuenta, verás una clave temporal para entregarla directamente a la persona.</p>
            @endunless
            <button class="b">{{ $cuenta->exists ? 'Guardar cambios' : 'Crear cuenta' }}</button>
        </form>
        @if($cuenta->exists && $cuenta->activo)
            <section>
                <h2>Acceso y dispositivos</h2>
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
