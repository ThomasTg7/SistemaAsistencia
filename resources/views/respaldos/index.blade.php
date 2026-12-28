@extends('layouts.app')
@section('titulo', 'Respaldos')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/respaldos.css') }}?v={{ filemtime(base_path('public/css/respaldos.css')) }}">
@endpush

@section('clase', 'pagina-respaldos')
@section('contenido')
    @php
        $fecha = static fn ($valor) => $valor?->timezone('America/Santiago')->format('d/m/Y H:i') ?? '—';
        $estados = ['en_curso' => 'En curso', 'verificado' => 'Verificado', 'fallido' => 'Fallido', 'retirado' => 'Retirado por conservación'];
    @endphp

    <div class="tope">
        <h1>Respaldos</h1>
        <form method="POST" action="{{ route('respaldos.crear') }}">
            @csrf
            <button class="b" type="submit">Crear ahora</button>
        </form>
    </div>

    @if (session('estado_respaldo'))
        <p class="respaldos-nota" role="status">{{ session('estado_respaldo') }}</p>
    @endif

    @if ($errors->any())
        <ul class="respaldos-alertas" role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    @if ($alertas)
        <ul class="respaldos-alertas" aria-label="Avisos de respaldo">
            @foreach ($alertas as $alerta)
                <li>{{ $alerta }}</li>
            @endforeach
        </ul>
    @endif

    <dl class="respaldos-resumen">
        <div>
            <dt>Última copia verificada</dt>
            <dd>{{ $ultima ? $fecha($ultima->fin) : 'Sin copias verificadas' }}</dd>
            @if ($ultima)
                <dd class="suave">{{ $ultima->disco_replica ? 'Local y réplica externa' : 'Solo local' }}</dd>
            @endif
        </div>
        <div>
            <dt>Próxima ejecución</dt>
            <dd>{{ $fecha($proxima) }}</dd>
            <dd class="suave">Hora de Santiago</dd>
        </div>
        <div>
            <dt>Último ensayo de restauración</dt>
            <dd>{{ $ensayo ? $fecha($ensayo->ensayado_en) : 'Sin ensayos registrados' }}</dd>
            @if ($ensayo)
                <dd class="suave">{{ number_format($ensayo->ensayo_ms / 1000, 2, ',', '.') }} s</dd>
            @endif
        </div>
    </dl>

    <section class="respaldos-seccion">
        <h2>Historial</h2>
        <ul class="respaldos-historial">
            @forelse ($historial as $respaldo)
                <li>
                    <div>
                        <strong>{{ $estados[$respaldo->estado] }}</strong>
                        <span class="suave">{{ $respaldo->origen === 'manual' ? 'Manual' : 'Programado' }} · {{ $fecha($respaldo->inicio) }}</span>
                        @if ($respaldo->bytes)
                            <span class="suave">{{ number_format($respaldo->bytes / 1024, 1, ',', '.') }} KiB</span>
                        @endif
                        @if ($respaldo->motivo)
                            <p>{{ $respaldo->motivo }}</p>
                        @endif
                    </div>
                    @if ($respaldo->estado === \App\Models\Respaldo::VERIFICADO)
                        <details>
                            <summary>Descargar copia</summary>
                            <form class="campos" method="POST" action="{{ route('respaldos.descargar', $respaldo) }}">
                                @csrf
                                <label>
                                    Confirma tu contraseña
                                    <input type="password" name="current_password" required autocomplete="current-password">
                                </label>
                                <p class="suave">El ZIP se abre sin contraseña. Guárdalo en un lugar privado.</p>
                                <button class="b claro" type="submit">Descargar ZIP</button>
                            </form>
                        </details>
                    @endif
                </li>
            @empty
                <li>Los intentos de copia aparecerán aquí.</li>
            @endforelse
        </ul>
        {{ $historial->links() }}
    </section>

    <section class="respaldos-seccion">
        <h2>Conservación</h2>
        <form class="respaldos-retencion campos" method="POST" action="{{ route('respaldos.retencion') }}">
            @csrf
            @method('PUT')
            <label>
                Copias verificadas a conservar
                <input type="number" name="retencion" min="1" max="365" required value="{{ old('retencion', $retencion) }}">
            </label>
            <button class="b claro" type="submit">Guardar</button>
        </form>
        <p class="suave">El cambio se aplica después de la siguiente copia verificada.</p>
    </section>
@endsection
