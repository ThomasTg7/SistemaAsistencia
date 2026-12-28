<!DOCTYPE html>
<html lang="es">
<head>@include('layouts.cabeza', ['titulo' => 'Elegir contraseña'])</head>
<body class="entrar">
    <div class="sello"><img src="{{ $ajustes->urlLogo() }}" alt="{{ $ajustes->nombre }}"><p>Control de asistencia</p></div>
    <form method="POST" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <h1>Elegir contraseña</h1>
        <label>Correo de recuperación <input type="email" name="email" value="{{ old('email', $email) }}" required maxlength="254" autocomplete="email"></label>
        <label>Contraseña nueva <input type="password" name="password" minlength="8" required autocomplete="new-password"></label>
        <label>Repite la contraseña nueva <input type="password" name="password_confirmation" required autocomplete="new-password"></label>
        @include('accesos.mensajes')
        <button type="submit" class="b">Actualizar contraseña</button>
        <a href="{{ route('password.request') }}">Solicitar otro enlace</a>
    </form>
</body>
</html>
