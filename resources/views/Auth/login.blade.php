<!DOCTYPE html>
<html lang="es">
<head>@include('layouts.cabeza', ['titulo' => 'Entrar'])</head>
<body class="entrar">
    <div class="sello"><img src="{{ $ajustes->urlLogo() }}" alt="{{ $ajustes->nombre }}"><p>Control de asistencia</p></div>
    <form method="POST" action="{{ route('login') }}">
        @csrf
        <h1>Entrar</h1>
        <label>Usuario <input name="usuario" value="{{ old('usuario') }}" required autofocus autocomplete="username" autocapitalize="none"></label>
        <label>Contraseña <input type="password" name="password" required autocomplete="current-password"></label>
        @if($ajustes->recordarme)
            <label class="casilla"><input type="checkbox" name="remember" value="1" @checked(old('remember'))> Recordarme por 7 días</label>
        @endif
        @include('accesos.mensajes')
        <button type="submit" class="b">Entrar</button>
        @if(\App\Support\AccesoCuenta::recuperacionDisponible())
            <a href="{{ route('password.request') }}">Olvidé mi contraseña</a>
        @endif
    </form>
</body>
</html>
