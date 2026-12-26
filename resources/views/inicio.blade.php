@extends('layouts.app')
@section('titulo', 'Inicio')

@php
    $saludo = match (true) { $ahora->hour < 5 => 'Buenas noches', $ahora->hour < 12 => 'Buenos días', $ahora->hour < 20 => 'Buenas tardes', default => 'Buenas noches' };
    $adentro = $tablero?->adentro();
@endphp

@section('contenido')
<div class="inicio">
    <div class="saludo">
        <img class="logo" src="{{ $ajustes->urlLogo() }}" alt="{{ $ajustes->nombre }}">
        <div><h1>{{ $saludo }}</h1><p>{{ $ahora->locale('es')->isoFormat('dddd D [de] MMMM') }}</p></div>
    </div>
    <nav class="botonera" aria-label="Secciones">
        @can('asistencia.marcar')<a class="principal" href="{{ route('asistencia.index') }}"><x-icono nombre="marcar"/>Marcar asistencia</a>@endcan
        @can('personas.ver')<a href="{{ route('trabajadores.index') }}"><x-icono nombre="personas"/>Personas</a>@endcan
        @can('historial.ver')<a href="{{ route('historial.index') }}"><x-icono nombre="historial"/>Historial</a>@endcan
        @can('turnos.ver')<a href="{{ route('configuracion.turnos.index') }}"><x-icono nombre="turnos"/>Turnos</a>@endcan
        <a href="{{ route('cuenta') }}"><x-icono nombre="cuenta"/>Mi cuenta</a>
    </nav>
    @if(auth()->user()->can('administrar') && !$ajustes->guia_completada)
        <section class="guia-inicial">
            <div><h2>Preparar la aplicación</h2><p>Revisa los turnos, agrega personas y comprueba tu primera copia.</p></div>
            <a class="b" href="{{ route('ayuda') }}">Ver pasos</a>
            <form action="{{ route('guia.finalizar') }}" method="POST">@csrf<button class="enlace">Ocultar guía</button></form>
        </section>
    @endif
    @if($alertaRespaldo)
        <p class="guia-inicial" role="status">Hay respaldos pendientes de revisión. <a class="enlace" href="{{ route('respaldos.index') }}">Ver estado</a></p>
    @endif
    @if(!$tablero)
        <section class="trabajando"><h2>{{ $saludo }}</h2>
            @can('asistencia.marcar')<a class="b" href="{{ route('asistencia.index') }}">Marcar asistencia</a>
            @elsecan('historial.ver')<a class="b" href="{{ route('historial.index') }}">Consultar historial</a>
            @elsecan('personas.ver')<a class="b" href="{{ route('trabajadores.index') }}">Ver personas</a>
            @elsecan('turnos.ver')<a class="b" href="{{ route('configuracion.turnos.index') }}">Ver turnos</a>
            @endcan
        </section>
    @else

    <section class="trabajando">
        <h2>{{ $adentro === 0 ? 'Nadie trabajando ahora' : trans_choice('{1} 1 persona trabajando ahora|[2,*] :count personas trabajando ahora', $adentro) }}</h2>
        @forelse($tablero->turnos as $fila)
            @php
                $hora = fn ($momento) => $momento === null ? null : \App\Asistencia\EjeTurnos::hora($fila->fecha, $momento);
                $h = $fila->horario;
                $faltan = $fila->faltan->count();
            @endphp
            <div class="turno-vivo">
                <div class="t"><b>{{ $fila->turno->nombre }}</b><span class="suave">{{ $fila->turno->empresa->nombre }}</span></div>
                <x-franja :eje="$eje" :desde="$hora($h->inicio)" :hasta="$hora($h->fin)" :extra="$hora($h->extrasHasta)" :ahora="$hora($ahora)"
                    :texto="'De '.$h->inicio->format('H:i').' a '.$h->fin->format('H:i')"/>
                <x-horas :eje="$eje"/>
                <div class="cuenta">
                    <span><span class="num">{{ $fila->adentro->count() }}</span>adentro</span>
                    @if($faltan > 0 && auth()->user()->can('personas.ver'))
                        <a class="{{ $fila->empezo ? 'alerta' : '' }}" href="{{ route('trabajadores.index', ['empresa_id' => $fila->turno->empresa_id, 'turno_id' => $fila->turno->id, 'fecha' => $fila->fecha, 'estado' => 'falta']) }}"><span class="num">{{ $faltan }}</span>{{ $fila->empezo ? 'sin ingreso' : 'por llegar' }}</a>
                    @elseif($faltan > 0)
                        <details class="desplegable">
                            <summary>{{ $faltan }} {{ $fila->empezo ? 'sin ingreso' : 'por llegar' }}</summary>
                            <ul>@foreach($fila->faltan as $persona)<li>{{ $persona->nombre_completo }}</li>@endforeach</ul>
                        </details>
                    @elseif($fila->adentro->isNotEmpty())
                        <span class="suave">Llegaron todos</span>
                    @endif
                    <span class="suave">{{ $ahora < $h->inicio ? 'Entran a las '.$h->inicio->format('H:i') : ($ahora < $h->fin ? 'Salen a las '.$h->fin->format('H:i') : 'El turno terminó a las '.$h->fin->format('H:i')) }}</span>
                </div>
            </div>
        @empty
            <p class="suave">No hay turnos abiertos en este momento.</p>
        @endforelse
    </section>

    @endif
    @can('historial.ver')
    <aside class="por-resolver">
        <h2>Por resolver</h2>
        @if($pendientes->isEmpty())
            <p class="suave">Nada por resolver. Todas las jornadas están completas.</p>
        @else
            <ul>
                @foreach($pendientes as $jornada)
                    @php($dia = $jornada->fecha->toDateString())
                    <li><a class="{{ $jornada->por_revisar ? 'revisar' : '' }}" href="{{ route('historial.index', ['rut' => $jornada->trabajador->rut, 'desde' => $dia, 'hasta' => $dia]) }}">
                        <b>{{ $jornada->trabajador->nombre_completo }}</b>{{ $jornada->por_revisar ? 'Marcó extra antes de tiempo' : 'Falta la salida' }}, {{ $jornada->fecha->locale('es')->isoFormat('dddd D') }}</a></li>
                @endforeach
            </ul>
            @if($totalPendientes > $pendientes->count())<p><a href="{{ route('historial.index', ['estado' => 'por_resolver']) }}">Ver las {{ $totalPendientes }} pendientes</a></p>@endif
        @endif
    </aside>
    @endcan
</div>
@endsection
