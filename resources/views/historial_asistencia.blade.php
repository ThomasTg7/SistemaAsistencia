@extends('layouts.app')
@section('titulo', 'Historial')

@php
    $admin = auth()->user()->isAdmin();
    $valor = fn (string $campo) => $filtros[$campo] ?? '';
    $con = fn (array $cambios) => route('historial.index', array_filter(array_merge($filtros, $cambios), fn ($v) => $v !== null && $v !== ''));
    $rango = $dia === null && ($valor('desde') || $valor('hasta'));
    $nombresCampo = ['ingreso' => 'Ingreso', 'salida' => 'Salida', 'horas_extras' => 'Extra'];
    $variasFechas = $dia === null;
    $empresaElegida = $empresas->firstWhere('id', $valor('empresa_id'));
@endphp

@section('contenido')
    <div class="tope">
        <h1>Historial</h1>
        @if($admin)<button type="button" class="b" data-abrir="dialogo-excel">Descargar Excel</button>@endif
    </div>
    @if($errors->any())<p class="vacio error" role="alert">{{ implode(' ', $errors->all()) }}</p>@endif

    <form method="GET" action="{{ route('historial.index') }}" id="form-historial">
        <div class="buscar">
            <input type="search" name="rut" maxlength="60" value="{{ $valor('rut') }}" placeholder="Nombre o RUT" aria-label="Buscar por nombre o RUT" autocomplete="off">
            <button type="submit" class="b">Buscar</button>
        </div>

        <nav class="dias" aria-label="Día">
            <a class="mover" href="{{ $con(['desde' => $dias->first()['dia']->addDays(4)->min($ahora)->toDateString(), 'hasta' => $dias->first()['dia']->addDays(4)->min($ahora)->toDateString()]) }}" @if($dias->first()['fecha'] === $ahora->toDateString()) hidden @endif>Más nuevos</a>
            @foreach($dias as $d)
                <a href="{{ $con(['desde' => $d['fecha'], 'hasta' => $d['fecha']]) }}" @if($dia === $d['fecha']) aria-current="date" @endif
                    aria-label="{{ $d['dia']->isoFormat('dddd D [de] MMMM') }}{{ $d['pendiente'] ? ', con jornadas por resolver' : '' }}">
                    {{ ucfirst(rtrim($d['dia']->isoFormat('ddd'), '.')) }}<span class="num">{{ $d['dia']->day }}</span>@if($d['pendiente'])<span class="punto"></span>@endif</a>
            @endforeach
            <a class="mover" href="{{ $con(['desde' => $dias->last()['dia']->subDays(4)->toDateString(), 'hasta' => $dias->last()['dia']->subDays(4)->toDateString()]) }}">Más antiguos</a>
        </nav>

        <div class="filtros">
            <a href="{{ $con(['desde' => null, 'hasta' => null]).(($valor('rut') || $valor('estado')) ? '' : (str_contains($con(['desde' => null, 'hasta' => null]), '?') ? '&' : '?').'todos=1') }}" @if($variasFechas && ! $rango) aria-current="true" @endif>Todos los días</a>
            <a href="{{ $con($valor('estado') === 'por_resolver' ? ['estado' => null] : ['estado' => 'por_resolver', 'desde' => null, 'hasta' => null]) }}" @if($valor('estado') === 'por_resolver') aria-current="true" @endif>Por resolver</a>
            @foreach($empresas->where('is_active', true) as $empresa)
                <a href="{{ $con(['empresa_id' => $valor('empresa_id') == $empresa->id ? null : $empresa->id, 'turno_id' => null]) }}" @if($valor('empresa_id') == $empresa->id) aria-current="true" @endif>{{ $empresa->nombre }}</a>
            @endforeach
        </div>

        <details class="mas-filtros desplegable" @if($rango || $valor('turno_id') || ($valor('estado') && $valor('estado') !== 'por_resolver')) open @endif>
            <summary>Elegir fechas, turno o estado</summary>
            <div class="campos">
                <div class="dos">
                    <label>Desde <input type="date" name="desde" value="{{ $rango ? $valor('desde') : '' }}"></label>
                    <label>Hasta <input type="date" name="hasta" value="{{ $rango ? $valor('hasta') : '' }}"></label>
                </div>
                <label>Empresa
                    <select name="empresa_id">
                        <option value="">Todas</option>
                        @foreach($empresas as $empresa)<option value="{{ $empresa->id }}" @selected($valor('empresa_id') == $empresa->id)>{{ $empresa->nombre }}</option>@endforeach
                    </select>
                </label>
                <label>Turno
                    <select name="turno_id">
                        <option value="">Todos</option>
                        @foreach($empresas as $empresa)
                            <optgroup label="{{ $empresa->nombre }}">@foreach($empresa->turnos as $turno)<option value="{{ $turno->id }}" @selected($valor('turno_id') == $turno->id)>{{ $empresa->nombre }}: {{ $turno->nombre }}</option>@endforeach</optgroup>
                        @endforeach
                    </select>
                </label>
                <label>Estado
                    <select name="estado">
                        <option value="">Todos</option>
                        <option value="por_resolver" @selected($valor('estado') === 'por_resolver')>Por resolver</option>
                        @foreach($estados as $estado)<option value="{{ $estado->value }}" @selected($valor('estado') === $estado->value)>{{ $estado->etiqueta() }}</option>@endforeach
                    </select>
                </label>
                <button type="submit" class="b claro">Aplicar</button>
            </div>
        </details>
    </form>

    <div class="resumen">
        <span><span class="num">{{ $totales['jornadas'] }}</span>{{ $totales['jornadas'] === 1 ? 'jornada' : 'jornadas' }}</span>
        <span><span class="num">{{ $totales['horas_extra'] }}</span>{{ $totales['horas_extra'] === 1 ? 'hora extra' : 'horas extra' }}</span>
        @if($totales['por_resolver'] > 0)<span class="alerta"><span class="num">{{ $totales['por_resolver'] }}</span>por resolver</span>@endif
        @if($valor('rut'))<span>de «{{ $valor('rut') }}» <a href="{{ $con(['rut' => null]) }}" style="text-decoration:underline">Quitar búsqueda</a></span>@endif
    </div>

    @if($jornadas->isEmpty())
        <p class="vacio">No hay jornadas con estos filtros. <a href="{{ route('historial.index') }}">Ver el último día con asistencia</a></p>
    @else
        <div class="jornadas">
            <div class="cab"><span></span><x-horas :eje="$eje"/><span></span></div>
            @foreach($jornadas as $jornada)
                @php
                    $estado = $jornada->estado($ahora);
                    $persona = $jornada->trabajador->nombre_completo;
                    $final = $jornada->horas_extra > 0 ? $jornada->extra_at : $jornada->salida_at;
                    $nota = match (true) {
                        $estado->value === 'por_revisar' => 'Extra por revisar',
                        $estado->value === 'incompleta' => 'Falta la salida',
                        $estado->value === 'en_curso' => 'Trabajando ahora',
                        $jornada->horas_extra > 0 => $jornada->horas_extra === 1 ? '1 hora extra' : $jornada->horas_extra.' horas extra',
                        default => 'Completa',
                    };
                    $corregidos = $jornada->correcciones->pluck('campo');
                @endphp
                <details class="jornada">
                    <summary>
                        <span class="quien"><b>{{ $persona }}</b><span class="suave">@if($variasFechas){{ ucfirst($jornada->fecha->locale('es')->isoFormat('ddd D/MM')) }}, @endif{{ $jornada->turno->nombre }}, {{ $jornada->empresa->nombre }}</span></span>
                        <span class="marcas"><span class="num">{{ $jornada->ingreso_at?->format('H:i') }}{{ $final ? ' a '.$final->format('H:i') : '' }}</span><span class="{{ in_array($estado->value, ['incompleta', 'por_revisar']) ? 'alerta' : 'suave' }}">{{ $nota }}</span></span>
                        <x-franja-jornada :eje="$eje" :jornada="$jornada" :ahora="$ahora"/>
                    </summary>
                    <div class="detalle">
                        <dl class="tiempos">
                            @foreach([['ingreso', 'Ingreso', $jornada->ingreso_at], ['salida', 'Salida', $jornada->salida_at], ['horas_extras', 'Extra', $jornada->extra_at]] as [$campo, $nombre, $hora])
                                <div><dt>{{ $nombre }}</dt><dd><span class="num">{{ $hora?->format('H:i') ?? '–' }}</span>
                                    @if($hora)<small>{{ $corregidos->contains($campo) ? 'Corregido' : $jornada->marcas->where('tipo.value', $campo)->last()?->origen->etiqueta() }}</small>@endif</dd></div>
                            @endforeach
                        </dl>
                        <div class="campos" style="gap:8px;align-content:start">
                            <p><span class="suave">RUT</span> {{ $jornada->trabajador->rut }}. <span class="suave">Turno del</span> {{ $jornada->fecha->format('d/m/Y') }}.</p>
                            @if(trim((string) $jornada->nota) !== '')<p class="nota">{{ trim($jornada->nota) }}</p>@endif
                            @foreach($jornada->correcciones as $c)
                                <p>{{ $nombresCampo[$c->campo] ?? $c->campo }}: {{ $c->valor_anterior?->format('d/m H:i') ?? 'sin hora' }} cambió a {{ $c->valor_nuevo?->format('d/m H:i') ?? 'sin hora' }}. Motivo: {{ $c->motivo }}. Por {{ $c->usuario }}.</p>
                            @endforeach
                            @if($admin)
                                <div><button type="button" class="b claro" data-corregir="{{ json_encode([
                                    'id' => $jornada->id, 'persona' => $persona, 'dia' => $jornada->fecha->format('d/m/Y'),
                                    'ingreso' => $jornada->ingreso_at?->format('Y-m-d\TH:i') ?? '',
                                    'salida' => $jornada->salida_at?->format('Y-m-d\TH:i') ?? '',
                                    'extra' => $jornada->extra_at?->format('Y-m-d\TH:i') ?? '',
                                    'tieneExtras' => $jornada->extras_hasta !== null,
                                ]) }}">Corregir</button></div>
                            @endif
                        </div>
                    </div>
                </details>
            @endforeach
        </div>
        @if($jornadas->hasPages())
            <nav class="paginas" aria-label="Páginas">
                @if($jornadas->onFirstPage())<span></span>@else<a class="b claro" href="{{ $jornadas->previousPageUrl() }}">Anterior</a>@endif
                <span>Página {{ $jornadas->currentPage() }} de {{ $jornadas->lastPage() }}</span>
                @if($jornadas->hasMorePages())<a class="b claro" href="{{ $jornadas->nextPageUrl() }}">Siguiente</a>@else<span></span>@endif
            </nav>
        @endif
    @endif

    @if($admin)
        <details class="limpieza desplegable">
            <summary>Respaldo y limpieza</summary>
            <p class="suave" style="margin-bottom:12px">Descarga el respaldo antes de eliminar. Personas, empresas y turnos se conservan.</p>
            <div class="botones">
                <a class="b claro" href="{{ route('historial.backup') }}">Descargar respaldo completo</a>
                <button type="button" class="b peligro" data-abrir="dialogo-eliminar">Eliminar todo</button>
            </div>
        </details>

        <dialog id="dialogo-excel">
            <h2>Descargar Excel</h2>
            <form method="GET" action="{{ route('historial.excel') }}" id="form-excel" class="campos">
                @foreach(['rut', 'empresa_id', 'turno_id', 'estado'] as $campo)@if($valor($campo) !== '')<input type="hidden" name="{{ $campo }}" value="{{ $valor($campo) }}">@endif @endforeach
                <p>{{ $valor('rut') ? 'Jornadas de «'.$valor('rut').'»' : 'Todas las personas' }}, {{ $empresaElegida ? $empresaElegida->nombre : 'todas las empresas' }}{{ $valor('turno_id') || $valor('estado') ? ', con los filtros de la pantalla' : '' }}.</p>
                <div class="filtros" style="padding:0;flex-wrap:wrap">
                    @foreach(['hoy' => 'Hoy', 'semana' => 'Esta semana', 'mes' => 'Este mes', 'mes-pasado' => 'Mes pasado', 'todo' => 'Todo'] as $clave => $texto)<button type="button" data-rango="{{ $clave }}" aria-pressed="false">{{ $texto }}</button>@endforeach
                </div>
                <div class="dos">
                    <label>Desde <input type="date" name="desde" value="{{ $valor('desde') }}"></label>
                    <label>Hasta <input type="date" name="hasta" value="{{ $valor('hasta') }}"></label>
                </div>
                <div class="guardar"><button type="submit" class="b">Descargar Excel</button><button type="button" class="b claro" data-cerrar>Cancelar</button></div>
            </form>
        </dialog>

        <dialog id="dialogo-corregir">
            <h2>Corregir jornada</h2>
            <p class="suave" id="corregir-quien" style="margin-bottom:14px"></p>
            <form id="form-corregir" class="campos">
                <input type="hidden" name="id">
                <label>Ingreso <input type="datetime-local" name="ingreso" required></label>
                <label>Salida <input type="datetime-local" name="salida"></label>
                <label id="campo-extra">Extra <input type="datetime-local" name="extra"></label>
                <label>Motivo <input name="motivo" maxlength="500" required autocomplete="off"></label>
                <label>Tu contraseña <input type="password" name="password" required autocomplete="current-password"></label>
                <label class="casilla"><input type="checkbox" name="anular" value="1"> Anular esta jornada completa</label>
                <p class="error" role="alert"></p>
                <div class="guardar"><button type="submit" class="b">Guardar corrección</button><button type="button" class="b claro" data-cerrar>Cancelar</button></div>
            </form>
        </dialog>

        <dialog id="dialogo-eliminar">
            <h2>Eliminar todos los registros</h2>
            <form id="form-eliminar" class="campos">
                <p>Se borrarán todas las jornadas, marcas y correcciones. No se puede deshacer.</p>
                <label>Escribe ELIMINAR para confirmar <input name="clave" required autocomplete="off"></label>
                <p class="error" role="alert"></p>
                <div class="guardar"><button type="submit" class="b peligro">Eliminar definitivamente</button><button type="button" class="b claro" data-cerrar>Cancelar</button></div>
            </form>
        </dialog>
    @endif
@endsection

@if($admin)
    @push('scripts')<x-script nombre="historial"/>@endpush
@endif
