@extends('layouts.app')
@section('titulo', 'Mi cuenta')
@include('accesos.estilos')

@section('contenido')
    <div class="tope"><h1>Mi cuenta</h1></div>
    <div class="hoja-simple accesos-hoja">
        @include('accesos.mensajes')
        <dl class="datos">
            <dt>Nombre</dt><dd>{{ auth()->user()->nombre }}</dd>
            <dt>Usuario</dt><dd>{{ auth()->user()->usuario }}</dd>
            <dt>Rol</dt><dd>{{ auth()->user()->rol->nombre }}</dd>
        </dl>

        @can('administrar')
            <p><a class="b claro" href="{{ route('usuarios.index') }}">Usuarios</a></p>
        @endcan

        <section>
            <h2>Cambiar contraseña</h2>
            <form method="POST" action="{{ route('password.change') }}" class="campos accesos-form">
                @csrf
                <label>Contraseña actual <input type="password" name="current_password" required autocomplete="current-password"></label>
                <label>Contraseña nueva <input type="password" name="new_password" minlength="8" required autocomplete="new-password"><small>Mínimo 8 caracteres.</small></label>
                <label>Repite la contraseña nueva <input type="password" name="new_password_confirmation" required autocomplete="new-password"></label>
                <button type="submit" class="b">Cambiar contraseña</button>
            </form>
        </section>

        <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="b claro">Cerrar sesión</button></form>
    </div>
@endsection
