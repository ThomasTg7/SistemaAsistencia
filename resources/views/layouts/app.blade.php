<!DOCTYPE html>
<html lang="es">
<head>@include('layouts.cabeza', ['titulo' => $__env->yieldContent('titulo')])</head>
<body class="@yield('clase')">
    @php
        $enlaces = array_filter([
            ['inicio', 'Inicio', 'inicio'],
            ['asistencia.index', 'Marcar', 'marcar'],
            ['trabajadores.index', 'Personas', 'personas'],
            ['historial.index', 'Historial', 'historial'],
            auth()->user()->isAdmin() ? ['configuracion.turnos.index', 'Turnos', 'turnos'] : null,
        ]);
    @endphp
    <a class="saltar" href="#contenido">Ir al contenido</a>
    <header class="cabecera">
        <a class="marca-nombre grande" href="{{ route('inicio') }}"><img class="logo" src="{{ asset('img/logo.png') }}" alt="">AGROPLUS</a>
        <nav aria-label="Principal">
            @foreach($enlaces as [$ruta, $nombre])<a href="{{ route($ruta) }}" @if(request()->routeIs($ruta)) aria-current="page" @endif>{{ $nombre }}</a>@endforeach
        </nav>
        <a class="mi-cuenta" href="{{ route('cuenta') }}">Mi cuenta</a>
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
