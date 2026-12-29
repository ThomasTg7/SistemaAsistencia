{{-- No usa layouts.* ni la base de datos: debe mostrarse aunque la base no responda. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0a3f11">
    <title>{{ $titulo }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(base_path('public/css/app.css')) }}">
</head>
<body class="pagina-error">
    <main>
        <img src="{{ asset('img/logo.png') }}" alt="" width="88" height="88">
        <h1>{{ $titulo }}</h1>
        <p>{{ $texto }}</p>
        <a class="b" href="{{ url('/') }}">Volver al inicio</a>
    </main>
</body>
</html>
