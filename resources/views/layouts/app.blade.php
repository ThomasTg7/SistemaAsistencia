<!DOCTYPE html>
<html lang="es">
<head>@include('layouts.cabeza', ['titulo' => $__env->yieldContent('titulo')])@stack('estilos')</head>
<body class="@yield('clase')">
    @php
        $usuario = auth()->user();
        $enlaces = array_filter([
            ['inicio', 'Inicio', 'inicio'],
            $usuario->can('asistencia.marcar') ? ['asistencia.index', 'Marcar', 'marcar'] : null,
            $usuario->can('personas.ver') ? ['trabajadores.index', 'Personas', 'personas'] : null,
            $usuario->can('historial.ver') ? ['historial.index', 'Historial', 'historial'] : null,
            $usuario->can('administrar') ? ['mas', 'Más', 'mas'] : ['cuenta', 'Cuenta', 'cuenta'],
        ]);
        $escritorio = $enlaces;
        if ($usuario->can('turnos.ver')) {
            array_splice($escritorio, -1, 0, [['configuracion.turnos.index', 'Turnos', 'turnos']]);
        }
        $enGestion = request()->routeIs('usuarios.*', 'roles.*', 'ajustes', 'ajustes.*', 'respaldos.*', 'actividad', 'ayuda');
    @endphp
    <a class="saltar" href="#contenido">Ir al contenido</a>
    <header class="cabecera">
        <a class="marca-nombre grande" href="{{ route('inicio') }}"><img class="logo" src="{{ $ajustes->urlLogo() }}" alt=""><span>{{ $ajustes->nombre }}</span></a>
        <nav aria-label="Principal">
            @foreach($escritorio as [$ruta, $nombre, $icono])
                <a href="{{ route($ruta) }}" @if(request()->routeIs($ruta)) aria-current="page" @elseif($ruta === 'mas' && $enGestion) aria-current="location" @endif>
                    <x-icono :nombre="$icono"/>{{ $nombre }}
                </a>
            @endforeach
        </nav>
        @can('administrar')<a class="mi-cuenta" href="{{ route('cuenta') }}" @if(request()->routeIs('cuenta')) aria-current="page" @endif><x-icono nombre="cuenta"/>Mi cuenta</a>@endcan
    </header>
    <main id="contenido">@yield('contenido')</main>
    <nav class="abajo" aria-label="Principal">
        @foreach($enlaces as [$ruta, $nombre, $icono])
            <a href="{{ route($ruta) }}" @if(request()->routeIs($ruta)) aria-current="page" @elseif($ruta === 'mas' && ($enGestion || request()->routeIs('cuenta', 'configuracion.turnos.index'))) aria-current="location" @endif><x-icono :nombre="$icono"/>{{ $nombre }}</a>
        @endforeach
    </nav>
    <div id="aviso" class="aviso" role="status" aria-live="polite"></div>
    <x-script nombre="app"/>
    @stack('scripts')
</body>
</html>
