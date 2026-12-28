@extends('layouts.app')
@section('titulo', 'Mi cuenta')
@include('accesos.estilos')

@section('clase', 'pagina-perfil')
@section('contenido')
    <div class="tope"><h1>Mi cuenta</h1></div>
    <div class="hoja-simple accesos-hoja">
        @include('accesos.mensajes')
        <section class="identidad">
            <h2><x-icono nombre="cuenta"/>Datos de la cuenta</h2>
            <dl class="datos">
                <dt>Nombre</dt><dd>{{ auth()->user()->nombre }}</dd>
                <dt>Usuario</dt><dd>{{ auth()->user()->usuario }}</dd>
                <dt>Rol</dt><dd>{{ auth()->user()->rol->nombre }}</dd>
            </dl>
        </section>

        @if(auth()->user()->requiere_cambio_clave)
            <p class="accesos-estado">Cambia tu clave temporal para empezar a usar la aplicación.</p>
        @else
            <div class="accesos-acciones">
                @can('administrar')
                    <a class="b claro" href="{{ route('usuarios.index') }}">Usuarios</a>
                @endcan
                @can('turnos.ver')
                    <a class="b claro" href="{{ route('configuracion.turnos.index') }}">Ver turnos</a>
                @endcan
                @if(\Illuminate\Support\Facades\Route::has('ayuda'))
                    <a class="b claro" href="{{ route('ayuda') }}">Ayuda</a>
                @endif
            </div>
        @endif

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

        @if(!auth()->user()->requiere_cambio_clave && \App\Support\AccesoCuenta::recuperacionDisponible())
            <section>
                <h2>Correo de recuperación</h2>
                <p>{{ auth()->user()->email_verified_at ? auth()->user()->email : 'Sin correo confirmado' }}</p>
                @if(auth()->user()->email_pendiente)
                    <p>Pendiente de confirmación: {{ auth()->user()->email_pendiente }}.</p>
                @endif
                <form method="POST" action="{{ route('correo.solicitar') }}" class="campos accesos-form">
                    @csrf
                    <label>Nuevo correo <input type="email" name="email" value="{{ old('email') }}" maxlength="254" required autocomplete="email"></label>
                    <label>Contraseña actual <input type="password" name="current_password" required autocomplete="current-password"></label>
                    <button class="b claro">Enviar confirmación</button>
                </form>
            </section>
        @endif

        <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="b claro">Cerrar sesión</button></form>
    </div>
@endsection
