@once
    @push('estilos')
        <link rel="stylesheet" href="{{ asset('css/accesos.css') }}?v={{ filemtime(public_path('css/accesos.css')) }}">
    @endpush
@endonce
