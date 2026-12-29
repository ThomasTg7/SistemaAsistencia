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

        @if(!auth()->user()->requiere_cambio_clave && \App\Support\AccesoCuenta::recuperacionDisponible())
            <section id="correo-recuperacion">
                <h2>Correo de recuperación</h2>
                @if(auth()->user()->email_verified_at)
                    <p>{{ auth()->user()->email }}</p>
                @elseif(!auth()->user()->email_pendiente)
                    <p class="accesos-estado" role="status">Agrega y confirma tu correo electrónico para poder recuperar tu contraseña.</p>
                @endif
                @if(auth()->user()->email_pendiente)
                    <p>Revisa la bandeja de {{ auth()->user()->email_pendiente }} y abre el enlace de confirmación.</p>
                @endif
                <form method="POST" action="{{ route('correo.solicitar') }}" class="campos accesos-form">
                    @csrf
                    <label>Correo electrónico <input type="email" name="email" value="{{ old('email', auth()->user()->email_pendiente) }}" maxlength="254" required autocomplete="email"></label>
                    <label>Contraseña actual <input type="password" name="current_password" required autocomplete="current-password"></label>
                    <button class="b claro">Enviar confirmación</button>
                </form>
                @if(auth()->user()->email_verified_at)
                    <button type="button" class="b peligro" data-abrir="dialogo-quitar-correo" aria-haspopup="dialog">Quitar correo</button>
                @endif
            </section>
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

        <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="b claro">Cerrar sesión</button></form>
    </div>

    @if(auth()->user()->email_verified_at && !auth()->user()->requiere_cambio_clave && \App\Support\AccesoCuenta::recuperacionDisponible())
        <dialog id="dialogo-quitar-correo" aria-labelledby="titulo-quitar-correo" @if($errors->quitarCorreo->any()) data-abrir-al-cargar @endif>
            <h2 id="titulo-quitar-correo">¿Quitar el correo de recuperación?</h2>
            <form method="POST" action="{{ route('correo.quitar') }}" class="campos">
                @csrf
                @method('DELETE')
                <p>Se quitará <strong style="overflow-wrap:anywhere">{{ auth()->user()->email }}</strong> de tu cuenta. Si olvidas tu contraseña, no podrás recuperarla por correo hasta que agregues otro.</p>
                <label>Contraseña actual <input type="password" name="current_password" maxlength="4096" required autocomplete="current-password"></label>
                <p class="error" role="alert">{{ $errors->quitarCorreo->first() }}</p>
                <div class="guardar">
                    <button type="submit" class="b peligro">Quitar correo</button>
                    <button type="button" class="b claro" data-cerrar>Cancelar</button>
                </div>
            </form>
        </dialog>
    @endif

    @if($envio)
        <dialog id="dialogo-correo-envio" aria-labelledby="titulo-correo-envio" data-abrir-al-cargar>
            <h2 id="titulo-correo-envio">¿Usar este correo también para la asistencia?</h2>
            <form method="POST" action="{{ route('ajustes.correo.recuperacion') }}" class="campos">
                @csrf
                <p>Tu correo de recuperación quedó confirmado<br><strong style="overflow-wrap:anywhere">{{ auth()->user()->email }}</strong></p>
                <p>Si aceptas, ahí llegarán los Excel de asistencia, con nombres, RUT y horarios de todas las empresas.</p>
                @if($envio->correo)
                    <p>Reemplazará a <strong style="overflow-wrap:anywhere">{{ $envio->correo }}</strong>, que dejará de recibirlos.</p>
                @endif
                <p>{{ $envio->activo ? 'El envío diario está activo a las '.$envio->hora.'.' : 'El envío diario está pausado y seguirá así. Puedes activarlo en Correo de asistencia.' }}</p>
                <div class="guardar">
                    <button type="submit" class="b">Aceptar</button>
                    <button type="button" class="b claro" data-cerrar>No, gracias</button>
                </div>
            </form>
        </dialog>
    @endif
@endsection
