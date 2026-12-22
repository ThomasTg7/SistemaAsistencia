<!DOCTYPE html>
<html lang="es">
<head>@include('layouts.cabeza', ['titulo' => 'Entrar'])</head>
<body class="entrar">
    <div class="sello"><img src="{{ asset('img/logo.png') }}" alt="AGROPLUS"></div>
    <form method="POST" action="{{ route('login') }}">
        @csrf
        <h1>Entrar</h1>
        <label>Usuario <input name="usuario" value="{{ old('usuario') }}" required autofocus autocomplete="username" autocapitalize="none"></label>
        <label>Contraseña <input type="password" name="password" required autocomplete="current-password"></label>
        <label class="casilla"><input type="checkbox" name="remember" value="1" @checked(old('remember'))> Recordarme por 7 días</label>
        @error('usuario')<p class="error" role="alert">{{ $message }}</p>@enderror
        <button type="submit" class="b">Entrar</button>
    </form>
</body>
</html>
