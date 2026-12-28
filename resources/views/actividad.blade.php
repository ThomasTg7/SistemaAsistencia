@extends('layouts.app')
@section('titulo', 'Actividad')
@section('clase', 'pagina-registro')
@section('contenido')
<div class="tope"><h1>Registro de actividad</h1></div>
<section class="bitacora campos">
    @if($errors->any())<p class="error" role="alert">{{ $errors->first() }}</p>@endif
    <form class="campos" method="GET">
        <label>Buscar<input type="search" name="buscar" maxlength="80" placeholder="Acción o referencia" value="{{ request('buscar') }}"></label>
        <label>Fecha<input type="date" name="fecha" value="{{ request('fecha') }}"></label>
        <label>Usuario<select name="usuario"><option value="">Todos</option>
            @foreach($usuarios as $nombre)<option @selected(request('usuario')===$nombre)>{{ $nombre }}</option>@endforeach
        </select></label>
        <label>Empresa<select name="empresa_id"><option value="">Todas</option>
            @foreach($empresas as $id=>$nombre)<option value="{{ $id }}" @selected(request('empresa_id')==$id)>{{ $nombre }}</option>@endforeach
        </select></label>
        <label>Acción<select name="accion"><option value="">Todas</option>
            @foreach($acciones as $nombre)<option value="{{ $nombre }}" @selected(request('accion')===$nombre)>{{ ucfirst(str_replace(['.', '_'], ' ', $nombre)) }}</option>@endforeach
        </select></label>
        <button class="b">Filtrar</button><a class="enlace" href="{{ route('actividad') }}">Limpiar</a>
    </form>
    <ol>
    @forelse($filas as $fila)
        <li>
            <p class="suave">{{ \Carbon\CarbonImmutable::parse($fila->fecha, 'UTC')->setTimezone('America/Santiago')->format('d/m/Y H:i') }} · {{ $fila->usuario ?? 'Sistema' }} · {{ $empresas[$fila->empresa_id] ?? 'General' }}</p>
            <b>{{ ucfirst(str_replace(['.', '_'], ' ', $fila->accion)) }}</b>
            @if($fila->referencia) · {{ $fila->recurso }} {{ $fila->referencia }} @endif
            @if($fila->recurso === 'Jornada' && ($original = $jornadas->get($fila->referencia)))
                <details class="desplegable">
                    <summary>Ver marcas y correcciones del {{ $original->fecha->format('d/m/Y') }}</summary>
                    @foreach($original->marcas as $marca)
                        <p>{{ $marca->tipo->etiqueta() }} · {{ $marca->marcada_at->format('d/m H:i') }} · {{ $marca->origen->etiqueta() }}</p>
                    @endforeach
                    @foreach($original->correcciones as $cambio)
                        <p>{{ $cambio->usuario }} · {{ ucfirst(str_replace('_at', '', $cambio->campo)) }} · {{ $cambio->valor_anterior?->format('d/m H:i') ?? 'Sin registro' }} → {{ $cambio->valor_nuevo?->format('d/m H:i') ?? 'Sin registro' }}</p>
                    @endforeach
                </details>
            @endif
            @if($datos = json_decode($fila->datos, true))
                <details class="desplegable"><summary>Ver detalle</summary>
                @foreach($datos as $campo => $valor)
                    <p>{{ ucfirst(str_replace('_', ' ', $campo)) }} · {{ is_array($valor) ? collect($valor)->flatten()->implode(', ') : (is_bool($valor) ? ($valor ? 'Sí' : 'No') : $valor) }}</p>
                @endforeach
                </details>
            @endif
        </li>
    @empty
        <li>Aún no hay acciones que coincidan con estos filtros.</li>
    @endforelse
    </ol>
    <nav class="botones" aria-label="Actividad">
        @if($filas->previousPageUrl())<a class="b claro" href="{{ $filas->previousPageUrl() }}">Anterior</a>@endif
        @if($filas->nextPageUrl())<a class="b claro" href="{{ $filas->nextPageUrl() }}">Siguiente</a>@endif
    </nav>
</section>
@endsection
