<nav class="accesos-pestanas" aria-label="Gestión de usuarios">
    <a href="{{ route('usuarios.index') }}" @if(request()->routeIs('usuarios.*')) aria-current="page" @endif>Cuentas</a>
    <a href="{{ route('roles.index') }}" @if(request()->routeIs('roles.*')) aria-current="page" @endif>Roles y permisos</a>
</nav>
