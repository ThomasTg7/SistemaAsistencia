<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administración - AGROPLUS R.M</title>
    <link rel="stylesheet" href="{{ asset('css/styles.css') }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" type="image/x-icon">
    <meta name="csrf-token" content="{{ csrf_token() }}">
</head>
<body>
    <header>
        <!-- ✅ Logo centrado nuevamente -->
        <img src="{{ asset('img/logo.png') }}" alt="AgroPlus Logo" class="logo">
    </header>

    <main>
        <section id="registro-asistencia">
            
            {{-- ✅ NUEVO: Indicador de Rol arriba del botón de configuración --}}
            <div class="user-role-badge">
                <span class="role-text">
                    @if(auth()->user()->isAdmin())
                        Administrador
                    @else
                        Coordinador
                    @endif
                </span>
            </div>

            <!-- ✅ Contenedor para el botón de configuración -->
            <div class="settings-container">
                <button id="account-settings-btn" class="account-settings-btn" aria-label="Abrir configuración de cuenta">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                </button>
            </div>

            <h1>Administración AGROPLUS R.M</h1>
            <p>Seleccione una opción en el menú para comenzar.</p>
            <div class="menu">
                <a href="{{ url('registro-asistencia') }}" class="btn">Registro Asistencia</a>
                <a href="{{ url('trabajadores') }}" class="btn">Perfiles y QR Trabajadores</a>
                <a href="{{ url('historial-asistencia') }}" class="btn">Historial de Asistencias</a>
                
                {{-- ✅ BOTÓN SOLO VISIBLE PARA ADMIN --}}
                @if(auth()->user()->isAdmin())
                    <a href="{{ url('configuracion-turnos') }}" class="btn">Configuración Turnos</a>
                @endif
            </div>
        </section>
    </main>

    <div id="account-modal" class="modal" style="display: none;">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Configuración de la Cuenta</h2>
                <button id="close-modal-btn" class="close-modal">&times;</button>
            </div>
            <div class="modal-body">
                
                {{-- ✅ FORMULARIO DE CAMBIO DE CONTRASEÑA SOLO PARA ADMIN --}}
                @if(auth()->user()->isAdmin())
                    <h3>Cambiar Contraseña</h3>
                    <form id="change-password-form">
                        {{-- ✅ NUEVO: Selector de usuario --}}
                        <div class="form-group">
                            <label for="target_usuario">Cambiar contraseña de:</label>
                            <select id="target_usuario" name="target_usuario" class="form-control">
                                <option value="">Mi Cuenta ({{ auth()->user()->nombre }})</option>
                                @foreach($usuarios as $usuario)
                                    @if($usuario->usuario !== auth()->user()->usuario)
                                        <option value="{{ $usuario->usuario }}">{{ $usuario->nombre }} ({{ $usuario->usuario }})</option>
                                    @endif
                                @endforeach
                            </select>
                        </div>

                        <div class="form-group" id="current-password-group">
                            <label for="current_password">Contraseña Actual</label>
                            <input type="password" id="current_password" name="current_password" required>
                            <small class="form-text">Solo necesaria al cambiar tu propia contraseña</small>
                        </div>
                        <div class="form-group">
                            <label for="new_password">Nueva Contraseña</label>
                            <input type="password" id="new_password" name="new_password" required>
                        </div>
                        <div class="form-group">
                            <label for="new_password_confirmation">Confirmar Nueva Contraseña</label>
                            <input type="password" id="new_password_confirmation" name="new_password_confirmation" required>
                        </div>
                        <div id="password-feedback" class="feedback-message" style="display: none;"></div>
                        <button type="submit" class="btn-modal btn-save">Guardar Cambios</button>
                    </form>

                    <hr class="modal-divider">
                @endif

               <h3>Cerrar Sesión</h3>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn-modal btn-logout">Cerrar Sesión</button>
                </form>

            </div>
        </div>
    </div>

    <footer>
        <p>&copy; 2025 AGROPLUS R.M Todos los derechos reservados.</p>
    </footer>

    <script src="{{ asset('js/inicio.js') }}"></script>
</body>
</html>
