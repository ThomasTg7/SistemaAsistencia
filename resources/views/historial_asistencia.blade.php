@extends('layouts.app')
@section('titulo', 'Historial')

@php
    $admin = auth()->user()->isAdmin();
    $valor = fn (string $campo) => $filtros[$campo] ?? '';
    $con = fn (array $cambios) => route('historial.index', array_filter(array_merge($filtros, $cambios), fn ($v) => $v !== null && $v !== ''));
    $nombresCampo = ['ingreso' => 'Ingreso', 'salida' => 'Salida', 'horas_extras' => 'Extra'];
    $empresaElegida = $empresas->firstWhere('id', $valor('empresa_id'));
    $turnoElegido = $empresas->flatMap->turnos->firstWhere('id', $valor('turno_id'));
    $fechaCorta = fn (string $f) => \Carbon\CarbonImmutable::parse($f)->format('d/m/Y');
    $irA = fn ($d) => $con(['desde' => $d->toDateString(), 'hasta' => $d->toDateString()]);
    $enHoy = $dias->last()['fecha'] === $ahora->toDateString();
    // Filtros elegidos además del día: se muestran juntos y se quitan de una vez.
    $activos = array_filter([
        $valor('rut') ? '«'.$valor('rut').'»' : null,
        $empresaElegida?->nombre,
        $turnoElegido ? 'turno '.$turnoElegido->nombre : null,
        $valor('estado') === 'por_resolver' ? 'por resolver' : ($valor('estado') ? \App\Asistencia\EstadoJornada::from($valor('estado'))->etiqueta() : null),
    ]);
    $titulo = match (true) {
        $dia !== null => ucfirst(\Carbon\CarbonImmutable::parse($dia)->locale('es')->isoFormat('dddd D [de] MMMM')),
        $valor('desde') && $valor('hasta') => 'Del '.$fechaCorta($valor('desde')).' al '.$fechaCorta($valor('hasta')),
        (bool) $valor('desde') => 'Desde el '.$fechaCorta($valor('desde')),
        (bool) $valor('hasta') => 'Hasta el '.$fechaCorta($valor('hasta')),
        default => 'Todos los días',
    };
@endphp

@section('contenido')
<div class="historial">
    <div class="tope">
        <h1>Historial</h1>
        @if($admin)<button type="button" class="b" data-abrir="dialogo-excel" aria-label="Descargar Excel"><span class="solo-pc">Descargar</span>Excel</button>@endif
    </div>
    @if($errors->any())<p class="vacio error" role="alert">{{ implode(' ', $errors->all()) }}</p>@endif

    <form method="GET" action="{{ route('historial.index') }}" class="buscar">
        <div class="con-lupa">
            <input type="search" name="rut" maxlength="60" value="{{ $valor('rut') }}" placeholder="Nombre o RUT" aria-label="Buscar por nombre o RUT" autocomplete="off" enterkeyhint="search">
            <button type="submit" aria-label="Buscar"><x-icono nombre="buscar"/></button>
        </div>
        <button type="button" class="b claro" data-abrir="dialogo-filtros">Filtros</button>
    </form>

    @if($dia !== null)
        <nav class="semana" aria-label="Día">
            <a class="mover" href="{{ $irA($dias->first()['dia']->subDay()) }}" aria-label="Días anteriores"><x-icono nombre="antes"/></a>
            <div class="dias">
                @foreach($dias as $d)
                    <a href="{{ $con(['desde' => $d['fecha'], 'hasta' => $d['fecha']]) }}" @if($dia === $d['fecha']) aria-current="date" @endif
                        aria-label="{{ $d['dia']->isoFormat('dddd D [de] MMMM') }}{{ $d['pendiente'] ? ', con jornadas por resolver' : '' }}">
                        {{ $d['fecha'] === $ahora->toDateString() ? 'Hoy' : ucfirst(rtrim($d['dia']->isoFormat('ddd'), '.')) }}<span class="num">{{ $d['dia']->day }}</span>@if($d['pendiente'])<span class="punto"></span>@endif</a>
                @endforeach
            </div>
            @if($enHoy)<span class="mover"></span>@else<a class="mover" href="{{ $irA($dias->last()['dia']->addDays(7)) }}" aria-label="Días siguientes"><x-icono nombre="despues"/></a>@endif
        </nav>
    @endif

    <div class="resumen">
        <h2>{{ $titulo }}</h2>
        <p>{{ $totales['jornadas'] === 1 ? '1 jornada' : $totales['jornadas'].' jornadas' }}@if($totales['horas_extra'] > 0), {{ $totales['horas_extra'] === 1 ? '1 hora extra' : $totales['horas_extra'].' horas extra' }}@endif
            @if($totales['por_resolver'] > 0 && $valor('estado') !== 'por_resolver')<a class="alerta" href="{{ $con(['estado' => 'por_resolver']) }}">{{ $totales['por_resolver'] }} por resolver</a>@endif</p>
        @if($activos || $dia === null)
            <p class="activos">@if($activos)<span>Viendo {{ implode(', ', $activos) }}</span>@endif <a href="{{ route('historial.index', $dia ? ['desde' => $dia, 'hasta' => $dia] : []) }}">{{ $dia ? 'Quitar filtros' : 'Volver a ver por día' }}</a></p>
        @endif
    </div>

    @if($jornadas->isEmpty())
        <p class="vacio">No hay jornadas con estos filtros. <a href="{{ route('historial.index') }}">Ver el último día con asistencia</a></p>
    @else
        <div class="jornadas">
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
                        default => '',
                    };
                    $corregidos = $jornada->correcciones->pluck('campo');
                @endphp
                <details class="jornada">
                    <summary>
                        <span class="quien"><b>{{ $persona }}</b><span class="suave">@if($dia === null){{ ucfirst(str_replace('.', '', $jornada->fecha->locale('es')->isoFormat('ddd D/MM'))) }}, @endif{{ $jornada->turno->nombre }}</span></span>
                        <span class="marcas"><b class="num">{{ $jornada->ingreso_at?->format('H:i') }}{{ $final ? ' a '.$final->format('H:i') : '' }}</b>@if($nota)<span class="{{ in_array($estado->value, ['incompleta', 'por_revisar']) ? 'alerta' : 'suave' }}">{{ $nota }}</span>@endif</span>
                    </summary>
                    <div class="detalle">
                        <div><x-franja-jornada :eje="$eje" :jornada="$jornada" :ahora="$ahora"/><x-horas :eje="$eje"/></div>
                        <dl class="tiempos">
                            @foreach([['ingreso', 'Ingreso', $jornada->ingreso_at], ['salida', 'Salida', $jornada->salida_at], ['horas_extras', 'Extra', $jornada->extra_at]] as [$campo, $nombre, $hora])
                                <div><dt>{{ $nombre }}</dt><dd><span class="num">{{ $hora?->format('H:i') ?? '–' }}</span>
                                    @if($hora)<small>{{ $corregidos->contains($campo) ? 'Corregido' : $jornada->marcas->where('tipo.value', $campo)->last()?->origen->etiqueta() }}</small>@endif</dd></div>
                            @endforeach
                        </dl>
                        <div class="campos" style="gap:8px;align-content:start">
                            <p>RUT {{ $jornada->trabajador->rut }}<br>{{ $jornada->empresa->nombre }}, turno del {{ $jornada->fecha->format('d/m/Y') }}</p>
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

    <dialog id="dialogo-filtros">
        <h2>Filtros</h2>
        <form method="GET" action="{{ route('historial.index') }}" class="campos">
            <input type="hidden" name="todos" value="1">
            @if($valor('rut'))<input type="hidden" name="rut" value="{{ $valor('rut') }}">@endif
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
            <div class="dos">
                <label>Desde <input type="date" name="desde" value="{{ $valor('desde') }}"></label>
                <label>Hasta <input type="date" name="hasta" value="{{ $valor('hasta') }}"></label>
            </div>
            <p class="suave">Sin fechas se ven todos los días.</p>
            <div class="guardar"><button type="submit" class="b">Ver resultados</button><button type="button" class="b claro" data-cerrar>Cancelar</button></div>
        </form>
    </dialog>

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
</div>
@endsection

@if($admin)
    @push('scripts')<x-script nombre="historial"/>@endpush
@endif
