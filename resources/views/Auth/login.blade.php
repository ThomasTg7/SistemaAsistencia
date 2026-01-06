<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión - AGROPLUS RM</title>
    <link rel="stylesheet" href="{{ asset('css/login.css') }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" type="image/x-icon">
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <header class="login-header">
                <img src="{{ asset('img/logo.png') }}" alt="AgroPlus Logo" class="logo">
                <h1>Iniciar Sesión</h1>
                <p>Bienvenido</p>
            </header>

            <form method="POST" action="{{ route('login') }}">
                @csrf

                <div class="form-group">
                    <label for="usuario">Usuario</label>
                    <input 
                        id="usuario" 
                        type="text" 
                        name="usuario" 
                        value="{{ old('usuario') }}" 
                        required 
                        autofocus 
                        placeholder="Escribe tu nombre de usuario"
                    >
                </div>

                <div class="form-group">
                    <label for="password">Contraseña</label>
                    <input 
                        id="password" 
                        type="password" 
                        name="password" 
                        required 
                        placeholder="Escribe tu contraseña"
                    >
                </div>

                <div class="form-group-checkbox">
                    <label class="checkbox-label">
                        <input 
                            type="checkbox" 
                            name="remember" 
                            value="1" 
                            {{ old('remember') ? 'checked' : '' }}
                        >
                        Recordarme por 7 días
                    </label>
                </div>

                @error('usuario')
                    <div class="error-message">
                        <span>{{ $message }}</span>
                    </div>
                @enderror

                <button type="submit" class="login-button">
                    Ingresar
                </button>
            </form>
        </div>
    </div>
</body>
</html>
