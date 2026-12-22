@extends('layouts.app')
@section('titulo', 'Mi cuenta')

@section('contenido')
    <div class="tope"><h1>Mi cuenta</h1></div>
    <div class="hoja-simple">
        <dl class="datos">
            <dt>Nombre</dt><dd>{{ auth()->user()->nombre }}</dd>
            <dt>Usuario</dt><dd>{{ auth()->user()->usuario }}</dd>
            <dt>Rol</dt><dd>{{ auth()->user()->isAdmin() ? 'Administrador' : 'Coordinador' }}</dd>
        </dl>

        @if(auth()->user()->isAdmin())
            <section>
                <h2>Cambiar contraseña</h2>
                <form id="form-clave" class="campos" style="margin-top:14px">
                    <label>De quién
                        <select name="target_usuario">
                            <option value="">Mi cuenta</option>
                            @foreach($usuarios->where('usuario', '!=', auth()->user()->usuario) as $usuario)
                                <option value="{{ $usuario->usuario }}">{{ $usuario->nombre }} ({{ $usuario->usuario }})</option>
                            @endforeach
                        </select>
                    </label>
                    <label id="campo-actual">Contraseña actual <input type="password" name="current_password" required autocomplete="current-password"></label>
                    <label>Contraseña nueva <input type="password" name="new_password" minlength="8" required autocomplete="new-password"><small>Mínimo 8 caracteres.</small></label>
                    <label>Repite la contraseña nueva <input type="password" name="new_password_confirmation" required autocomplete="new-password"></label>
                    <p class="error" role="alert"></p>
                    <button type="submit" class="b">Cambiar contraseña</button>
                </form>
            </section>
        @endif

        <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="b claro">Cerrar sesión</button></form>
    </div>
@endsection

@if(auth()->user()->isAdmin())
    @push('scripts')<x-script nombre="cuenta"/>@endpush
@endif
