<!DOCTYPE html>
<html lang="es">
<head>@include('layouts.cabeza', ['titulo' => 'Recuperar acceso'])</head>
<body class="entrar">
    <div class="sello"><img src="{{ $ajustes->urlLogo() }}" alt="{{ $ajustes->nombre }}"><p>Control de asistencia</p></div>
    <form method="POST" action="{{ route('password.email') }}">
        @csrf
        <h1>Recuperar acceso</h1>
        <label>Correo de recuperación <input type="email" name="email" value="{{ old('email') }}" required maxlength="254" autocomplete="email"></label>
        @include('accesos.mensajes')
        <button type="submit" class="b">Solicitar enlace</button>
        <a href="{{ route('login') }}">Volver a Entrar</a>
    </form>
</body>
</html>
