@extends('layouts.app')
@section('titulo', 'Historial')

@php
    $exportar = auth()->user()->can('historial.exportar');
    $corregir = auth()->user()->can('historial.corregir');
    $anular = auth()->user()->can('historial.anular');
    $valor = fn (string $campo) => $filtros[$campo] ?? '';
    $periodos = ['mes' => 'Este mes', 'mes_anterior' => 'Mes anterior', 'anio' => 'Este año', 'anio_anterior' => 'Año anterior'];
    $clavePeriodo = request()->query('periodo');
    $periodoElegido = $periodos[$clavePeriodo] ?? null;
    $temporadaElegida = $periodoElegido ? null : $temporadas->firstWhere('id', request()->query('temporada'));
    $fechaElegida = $periodoElegido || $temporadaElegida || request()->filled('desde') || request()->filled('hasta');
    $consulta = $filtros;
    if (!$fechaElegida || $periodoElegido || $temporadaElegida) {
        unset($consulta['desde'], $consulta['hasta']);
    }
    if ($periodoElegido) {
        $consulta['periodo'] = $clavePeriodo;
    } elseif ($temporadaElegida) {
        $consulta['temporada'] = $temporadaElegida->id;
    } elseif (!$fechaElegida && request()->boolean('todos')) {
        $consulta['todos'] = 1;
    }
    $con = fn (array $cambios) => route('historial.index', array_filter(array_replace($consulta, $cambios), fn ($v) => $v !== null && $v !== ''));
    $nombresCampo = ['ingreso' => 'Ingreso', 'salida' => 'Salida', 'horas_extras' => 'Extra'];
    $empresaElegida = $empresas->firstWhere('id', $valor('empresa_id'));
    $turnoElegido = $empresas->flatMap->turnos->firstWhere('id', $valor('turno_id'));
    $fechaCorta = fn (string $f) => \Carbon\CarbonImmutable::parse($f)->format('d/m/Y');
    $irA = fn ($d) => $con(['desde' => $d->toDateString(), 'hasta' => $d->toDateString(), 'temporada' => null, 'periodo' => null, 'todos' => null]);
    $enHoy = $dias->last()['fecha'] === $ahora->toDateString();
    $titulo = match (true) {
        $dia !== null => ucfirst(\Carbon\CarbonImmutable::parse($dia)->locale('es')->isoFormat('dddd D [de] MMMM')),
        $valor('desde') && $valor('hasta') => 'Del '.$fechaCorta($valor('desde')).' al '.$fechaCorta($valor('hasta')),
        (bool) $valor('desde') => 'Desde el '.$fechaCorta($valor('desde')),
        (bool) $valor('hasta') => 'Hasta el '.$fechaCorta($valor('hasta')),
        default => 'Todos los días',
    };
    $etiquetaFechas = match (true) {
        $temporadaElegida !== null => 'Temporada · '.$temporadaElegida->nombre,
        $periodoElegido !== null => $periodoElegido,
        $fechaElegida && $dia !== null => 'Fecha · '.$fechaCorta($dia),
        $fechaElegida => $titulo,
        default => null,
    };
    $activos = array_filter([
        'rut' => $valor('rut') !== '' ? 'Búsqueda · «'.$valor('rut').'»' : null,
        'empresa_id' => $empresaElegida ? 'Empresa · '.$empresaElegida->nombre : null,
        'turno_id' => $turnoElegido ? 'Turno · '.$turnoElegido->nombre : null,
        'estado' => $valor('estado') === 'por_resolver' ? 'Con avisos' : ($valor('estado') ? \App\Asistencia\EstadoJornada::from($valor('estado'))->etiqueta() : null),
        'sin_salida' => $valor('sin_salida') ? 'Sin salida' : null,
        'fechas' => $etiquetaFechas,
        'todos' => isset($consulta['todos']) && $valor('rut') === '' && $valor('estado') === '' ? 'Todos los días' : null,
    ]);
@endphp

@section('contenido')
<div class="historial">
    <div class="tope">
        <h1>Historial</h1>
        @if($exportar)
            <div style="display:flex;flex-wrap:wrap;gap:8px">
                @can('administrar')
                    <button type="button" class="b claro" data-abrir="dialogo-correo" aria-haspopup="dialog" aria-label="Enviar Excel por correo">Enviar<span class="solo-pc"> Excel</span> por correo</button>
                @endcan
                <button type="button" class="b" data-abrir="dialogo-excel" aria-label="Descargar Excel"><span class="solo-pc">Descargar</span>Excel</button>
            </div>
        @endif
    </div>
    @if(session('estado'))<p class="guia-inicial" role="status">{{ session('estado') }}</p>@endif
    @if($errors->any())<p class="vacio error" role="alert">{{ implode(' ', $errors->all()) }}</p>@endif

    <form method="GET" action="{{ route('historial.index') }}" class="buscar">
        @foreach($consulta as $campo => $valorConsulta)
            @if($campo !== 'rut')<input type="hidden" name="{{ $campo }}" value="{{ $valorConsulta }}">@endif
        @endforeach
        <div class="con-lupa">
            <input type="search" name="rut" maxlength="60" value="{{ $valor('rut') }}" placeholder="Nombre o RUT" aria-label="Buscar por nombre o RUT" autocomplete="off" enterkeyhint="search">
            <button type="submit" aria-label="Buscar"><x-icono nombre="buscar"/></button>
        </div>
        <button type="button" class="b claro control-filtros" data-abrir="dialogo-filtros" aria-haspopup="dialog" aria-controls="dialogo-filtros">
            Filtros
            @if($activos)<span class="filtros-cuenta">{{ count($activos) }}<span class="solo-lector"> activos</span></span>@endif
        </button>
    </form>

    @if($activos)
        <section class="historial-filtros-activos" aria-labelledby="titulo-filtros-activos">
            <div>
                <p id="titulo-filtros-activos">Filtros activos</p>
                <a class="enlace filtros-restablecer" href="{{ route('historial.index') }}">Limpiar filtros</a>
            </div>
            <ul class="filtros-aplicados">
                @foreach($activos as $campo => $etiqueta)
                    @php
                        $quitar = $campo === 'fechas' ? ['desde' => null, 'hasta' => null, 'temporada' => null, 'periodo' => null, 'todos' => 1] : [$campo => null];
                    @endphp
                    <li><a class="filtro-aplicado" href="{{ $con($quitar) }}" aria-label="Quitar filtro {{ $etiqueta }}"><span>{{ $etiqueta }}</span><span aria-hidden="true">×</span></a></li>
                @endforeach
            </ul>
        </section>
    @endif

    @if($dia !== null)
        <nav class="semana" aria-label="Día">
            <a class="mover" href="{{ $irA($dias->first()['dia']->subDay()) }}" aria-label="Días anteriores"><x-icono nombre="antes"/></a>
            <div class="dias">
                @foreach($dias as $d)
                    <a href="{{ $irA($d['dia']) }}" @if($dia === $d['fecha']) aria-current="date" @endif
                        aria-label="{{ $d['dia']->isoFormat('dddd D [de] MMMM') }}{{ $d['pendiente'] ? ', con avisos de asistencia' : '' }}">
                        {{ $d['fecha'] === $ahora->toDateString() ? 'Hoy' : ucfirst(rtrim($d['dia']->isoFormat('ddd'), '.')) }}<span class="num">{{ $d['dia']->day }}</span>@if($d['pendiente'])<span class="punto"></span>@endif</a>
                @endforeach
            </div>
            @if($enHoy)<span class="mover"></span>@else<a class="mover" href="{{ $irA($dias->last()['dia']->addDays(7)) }}" aria-label="Días siguientes"><x-icono nombre="despues"/></a>@endif
        </nav>
    @endif

    <div class="resumen">
        <h2>{{ $titulo }}</h2>
        <p>{{ $totales['jornadas'] === 1 ? '1 jornada' : $totales['jornadas'].' jornadas' }}@if($totales['horas_extra'] > 0), {{ $totales['horas_extra'].' con horas extra' }}@endif
            @if($totales['por_resolver'] > 0 && $valor('estado') !== 'por_resolver')<a class="alerta" href="{{ $con(['estado' => 'por_resolver'] + ($fechaElegida ? [] : ['desde' => $valor('desde'), 'hasta' => $valor('hasta')])) }}">{{ $totales['por_resolver'] }} con avisos</a>@endif</p>
    </div>

    @if($jornadas->isEmpty())
        <p class="vacio"><x-icono nombre="historial"/>{{ $activos ? 'No hay jornadas con estos filtros.' : 'No hay jornadas.' }}</p>
    @else
        <div class="jornadas">
            @foreach($jornadas as $jornada)
                @php
                    $estado = $jornada->estado($ahora);
                    $persona = $jornada->trabajador->nombre_completo;
                    $final = $jornada->salida_at?->max($jornada->extra_at ?? $jornada->salida_at);
                    $anulada = $estado === \App\Asistencia\EstadoJornada::Anulada;
                    $nota = match (true) {
                        $anulada => 'Anulada',
                        $estado->value === 'incompleta' => 'Sin salida registrada',
                        $estado->value === 'en_curso' => 'Trabajando ahora',
                        $jornada->horas_extra > 0 => 'Con horas extra',
                        default => '',
                    };
                    $corregidos = $jornada->correcciones->pluck('campo');
                @endphp
                <details class="jornada">
                    <summary>
                        <span class="quien"><b>{{ $persona }}</b><span class="suave">@if($dia === null){{ ucfirst(str_replace('.', '', $jornada->fecha->locale('es')->isoFormat('ddd D/MM'))) }}, @endif{{ $jornada->turno->nombre }}</span></span>
                        <span class="marcas"><b class="num">{{ $jornada->ingreso_at?->format('H:i') }}{{ $final ? ' a '.$final->format('H:i') : '' }}</b>@if($nota)<span class="{{ $estado->value === 'incompleta' ? 'alerta' : 'suave' }}">{{ $nota }}</span>@endif</span>
                    </summary>
                    <div class="detalle">
                        @unless($anulada)<div><x-franja-jornada :eje="$eje" :jornada="$jornada" :ahora="$ahora"/><x-horas :eje="$eje"/></div>@endunless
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
                            @if(($corregir || $anular) && ! $anulada)
                                <div><button type="button" class="b claro" data-corregir="{{ json_encode([
                                    'id' => $jornada->id, 'persona' => $persona, 'dia' => $jornada->fecha->format('d/m/Y'),
                                    'ingreso' => $jornada->ingreso_at?->format('Y-m-d\TH:i') ?? '',
                                    'salida' => $jornada->salida_at?->format('Y-m-d\TH:i') ?? '',
                                    'extra' => $jornada->extra_at?->format('Y-m-d\TH:i') ?? '',
                                    'tieneExtras' => $jornada->extras_hasta !== null,
                                ]) }}">{{ $corregir ? 'Corregir' : 'Anular' }}</button></div>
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

    <dialog id="dialogo-filtros" aria-labelledby="titulo-dialogo-filtros">
        <h2 id="titulo-dialogo-filtros">Filtros</h2>
        <form method="GET" action="{{ route('historial.index') }}" class="campos" id="form-filtros-historial">
            <input type="hidden" name="todos" value="1">
            @if($valor('rut') !== '')<input type="hidden" name="rut" value="{{ $valor('rut') }}">@endif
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
                    <option value="por_resolver" @selected($valor('estado') === 'por_resolver')>Con avisos</option>
                    @foreach($estados as $estado)<option value="{{ $estado->value }}" @selected($valor('estado') === $estado->value)>{{ $estado->etiqueta() }}</option>@endforeach
                </select>
            </label>
            <label class="casilla"><input type="checkbox" name="sin_salida" value="1" @checked($valor('sin_salida'))> Sin salida</label>
            <div class="dos">
                <label>Desde <input type="date" name="desde" value="{{ $valor('desde') }}"></label>
                <label>Hasta <input type="date" name="hasta" value="{{ $valor('hasta') }}"></label>
            </div>
            <p class="suave">Sin fechas se ven todos los días.</p>
            <div class="botones" aria-label="Períodos rápidos">
                @foreach($periodos as $clave => $etiqueta)
                    <button class="b claro" type="submit" name="periodo" value="{{ $clave }}">{{ $etiqueta }}</button>
                @endforeach
            </div>
            @if($temporadas->isNotEmpty())
                <label>O usar una temporada guardada
                    <select name="temporada"><option value="">Usar las fechas de arriba</option>
                    @foreach($temporadas as $temporada)<option value="{{ $temporada->id }}" data-desde="{{ $temporada->desde }}" data-hasta="{{ $temporada->hasta }}" @selected($temporadaElegida?->id === $temporada->id)>{{ $temporada->nombre }} · {{ $fechaCorta($temporada->desde) }} a {{ $fechaCorta($temporada->hasta) }}</option>@endforeach
                    </select>
                </label>
            @endif
            <div class="guardar"><button type="submit" class="b">Ver resultados</button><button type="button" class="b claro" data-cerrar>Cancelar</button></div>
        </form>
        @can('administrar')
            <details class="desplegable">
                <summary>Guardar una temporada</summary>
                <form method="POST" class="campos" action="{{ route('temporadas.store') }}">@csrf
                    <label>Nombre<input name="nombre" required maxlength="60" placeholder="Verano 2027"></label>
                    <div class="dos">
                        <label>Desde<input type="date" name="desde" required value="{{ $valor('desde') }}"></label>
                        <label>Hasta<input type="date" name="hasta" required value="{{ $valor('hasta') }}"></label>
                    </div>
                    <button class="b claro">Guardar y consultar</button>
                </form>
            </details>
        @endcan
    </dialog>

    @if($exportar)
        @can('administrar')
            @php($errorEnvio = $errors->first('destino') ?: $errors->first('current_password') ?: $errors->first('diario') ?: $errors->first('hora'))
            <dialog id="dialogo-correo" aria-labelledby="titulo-correo" @if($errorEnvio) data-abrir-al-cargar @endif>
                <h2 id="titulo-correo">{{ $totales['jornadas'] ? 'Enviar Excel por correo' : 'Enviar correo de prueba' }}</h2>
                <form method="POST" action="{{ route('historial.correo', $filtros) }}" class="campos" id="form-correo" data-diario="{{ $envio->correo }}">
                    @csrf
                    <label>Correo de destino <input type="email" name="destino" maxlength="254" required autocomplete="email" placeholder="nombre@empresa.cl" value="{{ old('destino', $envio->correo) }}"></label>
                    <fieldset class="opciones" id="correo-diario">
                        <legend>¿Usar este correo también para el envío diario?</legend>
                        <label class="casilla"><input type="radio" name="diario" value="0" @checked(!old('diario'))> No, solo por esta vez</label>
                        <label class="casilla"><input type="radio" name="diario" value="1" @checked(old('diario'))> Sí, usarlo todos los días</label>
                        <div class="campos" id="correo-diario-detalle" hidden>
                            <p>{{ $envio->activo ? 'El envío diario seguirá activo' : 'Se activará el envío diario' }}, con las jornadas nuevas o corregidas de todas las empresas. El primero incluye todo lo pendiente.@if($envio->correo) Reemplazará a <strong style="overflow-wrap:anywhere">{{ $envio->correo }}</strong>.@endif</p>
                            <x-hora-envio :valor="old('hora', $envio->hora)" :recomendada="$horaRecomendada"/>
                            <label>Contraseña de tu cuenta <input type="password" name="current_password" autocomplete="current-password"></label>
                        </div>
                    </fieldset>
                    <p><strong>{{ $titulo }}</strong><br>{{ implode(' · ', array_diff_key($activos, ['fechas' => true, 'todos' => true])) }}</p>
                    @if($totales['jornadas'])
                        <p>Se enviará un Excel sin contraseña con {{ $totales['jornadas'] }} {{ $totales['jornadas'] === 1 ? 'jornada' : 'jornadas' }} de todas las páginas que coinciden con tus filtros. Incluye nombres, RUT y horarios.</p>
                    @else
                        <p>No hay asistencias con estos filtros. Se enviará un mensaje de prueba sin archivos ni datos personales.</p>
                    @endif
                    <p class="error" role="alert">{{ $errorEnvio }}</p>
                    <input type="hidden" name="cantidad" value="{{ $totales['jornadas'] }}">
                    <input type="hidden" name="operacion" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <div class="guardar">
                        <button type="submit" class="b">{{ $totales['jornadas'] ? 'Enviar Excel' : 'Enviar prueba' }}</button>
                        <button type="button" class="b claro" data-cerrar>Cancelar</button>
                    </div>
                </form>
            </dialog>
        @endcan
        <dialog id="dialogo-excel">
            <h2>Descargar Excel</h2>
            <form method="GET" action="{{ route('historial.excel') }}" id="form-excel" class="campos">
                @foreach(['rut', 'empresa_id', 'turno_id', 'estado', 'sin_salida'] as $campo)@if($valor($campo) !== '')<input type="hidden" name="{{ $campo }}" value="{{ $valor($campo) }}">@endif @endforeach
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

    @endif
    @if($corregir || $anular)
        <dialog id="dialogo-corregir">
            <h2>{{ $corregir ? 'Corregir jornada' : 'Anular jornada' }}</h2>
            <p class="suave" id="corregir-quien" style="margin-bottom:14px"></p>
            <form id="form-corregir" class="campos">
                <input type="hidden" name="id">
                <label>Ingreso <input type="datetime-local" name="ingreso" required></label>
                <label>Salida <input type="datetime-local" name="salida"></label>
                <label id="campo-extra">Extra <input type="datetime-local" name="extra"></label>
                <label>Motivo <input name="motivo" maxlength="500" required autocomplete="off"></label>
                <label>Tu contraseña <input type="password" name="password" required autocomplete="current-password"></label>
                <label class="casilla" @if(!$anular || !$corregir) hidden @endif><input type="checkbox" name="anular" value="1" @checked(!$corregir)> Anular esta jornada completa</label>
                <p class="error" role="alert"></p>
                <div class="guardar"><button type="submit" class="b">Guardar corrección</button><button type="button" class="b claro" data-cerrar>Cancelar</button></div>
            </form>
        </dialog>

    @endif
</div>
@endsection

@if($exportar || $corregir || $anular || $temporadas->isNotEmpty())
    @push('scripts')<x-script nombre="historial"/>@endpush
@endif

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/filtros.css') }}">
@endpush
