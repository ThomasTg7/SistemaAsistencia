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
            $usuario->can('administrar') ? ['mas', 'Más', 'cuenta'] : ['cuenta', 'Cuenta', 'cuenta'],
        ]);
    @endphp
    <a class="saltar" href="#contenido">Ir al contenido</a>
    <header class="cabecera">
        <a class="marca-nombre grande" href="{{ route('inicio') }}"><img class="logo" src="{{ $ajustes->urlLogo() }}" alt=""><span>{{ $ajustes->nombre }}</span></a>
        <nav aria-label="Principal">
            @foreach($enlaces as [$ruta, $nombre])<a href="{{ route($ruta) }}" @if(request()->routeIs($ruta)) aria-current="page" @endif>{{ $nombre }}</a>@endforeach
        </nav>
        @can('administrar')<a class="mi-cuenta" href="{{ route('cuenta') }}">Mi cuenta</a>@endcan
    </header>
    <main id="contenido">@yield('contenido')</main>
    <nav class="abajo" aria-label="Principal">
        @foreach($enlaces as [$ruta, $nombre, $icono])
            <a href="{{ route($ruta) }}" @if(request()->routeIs($ruta)) aria-current="page" @endif><x-icono :nombre="$icono"/>{{ $nombre }}</a>
        @endforeach
    </nav>
    <div id="aviso" class="aviso" role="status" aria-live="polite"></div>
    <x-script nombre="app"/>
    @stack('scripts')
</body>
</html>
