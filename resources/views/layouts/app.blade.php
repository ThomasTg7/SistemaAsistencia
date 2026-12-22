<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('titulo') · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body>
    @php
        $enlaces = [
            ['inicio', 'Inicio', 'M3 11l9-8 9 8v9a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z', true],
            ['asistencia.index', 'Marcar', 'M4 8V4h4M16 4h4v4M20 16v4h-4M8 20H4v-4M8 12h8', true],
            ['trabajadores.index', 'Personas', 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21a7 7 0 0 1 14 0M17 4a4 4 0 0 1 0 7M18 14a7 7 0 0 1 4 7', true],
            ['historial.index', 'Historial', 'M5 4h14v17H5zM9 2v4M15 2v4M8 11h8M8 15h5', true],
            ['configuracion.turnos.index', 'Turnos', 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 7v5l3 2', auth()->user()->isAdmin()],
        ];
    @endphp
    <a class="saltar" href="#contenido">Ir al contenido</a>
    <nav class="navegacion" aria-label="Principal">
        @foreach($enlaces as [$ruta, $nombre, $icono, $visible])
            @if($visible)
                <a href="{{ route($ruta) }}" @if(request()->routeIs($ruta)) aria-current="page" @endif>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icono }}"/></svg>
                    <span>{{ $nombre }}</span>
                </a>
            @endif
        @endforeach
    </nav>
    <main id="contenido">
        <h1>@yield('titulo')</h1>
        @yield('contenido')
    </main>
    <div id="aviso" class="aviso" role="status" aria-live="polite" hidden></div>
    <script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}"></script>
    @stack('scripts')
</body>
</html>
