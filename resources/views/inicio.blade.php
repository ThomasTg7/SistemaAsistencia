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
        @can('asistencia.marcar')<a class="principal" href="{{ route('asistencia.index') }}"><x-icono nombre="marcar"/>Marcar asistencia<x-icono nombre="flecha"/></a>@endcan
        @can('personas.ver')<a href="{{ route('trabajadores.index') }}"><x-icono nombre="personas"/>Personas<x-icono nombre="despues"/></a>@endcan
        @can('historial.ver')<a href="{{ route('historial.index') }}"><x-icono nombre="historial"/>Historial<x-icono nombre="despues"/></a>@endcan
        @can('turnos.ver')<a href="{{ route('configuracion.turnos.index') }}"><x-icono nombre="turnos"/>Turnos<x-icono nombre="despues"/></a>@endcan
        <a href="{{ route('cuenta') }}"><x-icono nombre="cuenta"/>Mi cuenta<x-icono nombre="despues"/></a>
    </nav>
    @if($avisoCorreo)
        <section class="guia-inicial" role="status">
            <div><strong>Problema con el envío diario.</strong> {{ $avisoCorreo }}</div>
            <a class="enlace" href="{{ route('ajustes.correo') }}">Revisar</a>
        </section>
    @endif
    @if(auth()->user()->can('administrar') && !$ajustes->guia_completada)
        <section class="guia-inicial">
            <div><h2>Preparar la aplicación</h2><p>Revisa los turnos, agrega personas y comprueba tu primera copia.</p></div>
            <a class="b" href="{{ route('ayuda') }}">Ver pasos</a>
            <form action="{{ route('guia.finalizar') }}" method="POST">@csrf<button class="enlace">Ocultar guía</button></form>
        </section>
    @endif
    @if($tablero)
    <dl class="indicadores" aria-label="Resumen de asistencia">
        <div><dt>Trabajando ahora</dt><dd>{{ $adentro }}<x-icono nombre="personas"/></dd></div>
        <div><dt>Sin ingreso</dt><dd>{{ $tablero->turnos->sum(fn ($fila) => $fila->empezo ? $fila->faltan->count() : 0) }}<x-icono nombre="faltan"/></dd></div>
        <div><dt>Turnos abiertos</dt><dd>{{ $tablero->turnos->count() }}<x-icono nombre="turnos"/></dd></div>
    </dl>
    <section class="trabajando">
        <div class="titulo-panel">
            <h2>Turnos de hoy</h2>
            <span class="hora-tablero">A las {{ $ahora->format('H:i') }}</span>
        </div>
        <p class="solo-lector">{{ $adentro === 0 ? 'Nadie trabajando ahora' : trans_choice('{1} 1 persona trabajando ahora|[2,*] :count personas trabajando ahora', $adentro) }}</p>
        @forelse($tablero->turnos as $fila)
            @php
                $hora = fn ($momento) => $momento === null ? null : \App\Asistencia\EjeTurnos::hora($fila->fecha, $momento);
                $h = $fila->horario;
                $faltan = $fila->faltan->count();
            @endphp
            <div class="turno-vivo">
                <div class="t"><b>{{ $fila->turno->nombre }}</b><span class="suave">{{ $fila->turno->empresa->nombre }}</span><span class="suave">{{ $h->inicio->format('H:i') }} &ndash; {{ $h->fin->format('H:i') }}</span></div>
                <div class="eje-turno"><x-franja :eje="$eje" :desde="$hora($h->inicio)" :hasta="$hora($h->fin)" :extra="$hora($h->extrasHasta)" :ahora="$hora($ahora)"
                    :texto="'De '.$h->inicio->format('H:i').' a '.$h->fin->format('H:i')"/>
                <x-horas :eje="$eje"/></div>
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
        <div class="titulo-panel">
            <h2>Avisos de asistencia ({{ $totalPendientes }})</h2>
            <a href="{{ route('historial.index') }}">Ver historial <x-icono nombre="flecha"/></a>
        </div>
        @if($pendientes->isEmpty())
            <p class="suave">No hay avisos de asistencia.</p>
        @else
            <ul>
                @foreach($pendientes as $jornada)
                    @php($dia = $jornada->fecha->toDateString())
                    <li><a href="{{ route('historial.index', ['rut' => $jornada->trabajador->rut, 'desde' => $dia, 'hasta' => $dia]) }}">
                        <b>{{ $jornada->trabajador->nombre_completo }}</b><span>Sin salida registrada, {{ $jornada->fecha->locale('es')->isoFormat('dddd D') }}</span><x-icono nombre="despues"/></a></li>
                @endforeach
            </ul>
            @if($totalPendientes > $pendientes->count())<p><a href="{{ route('historial.index', ['estado' => 'por_resolver']) }}">Ver los {{ $totalPendientes }} avisos</a></p>@endif
        @endif
    </aside>
    @endcan
</div>
@endsection
    @if(!auth()->user()->email_verified_at && !auth()->user()->requiere_cambio_clave && \App\Support\AccesoCuenta::recuperacionDisponible())
        <section class="guia-inicial">
            <div>
                <h2>Recuperación de contraseña</h2>
                <p>{{ auth()->user()->email_pendiente ? 'Abre el enlace que enviamos a tu correo para confirmar tu dirección.' : 'Agrega tu correo electrónico para poder recuperar tu contraseña.' }}</p>
            </div>
            <a class="b claro" href="{{ route('cuenta') }}#correo-recuperacion">{{ auth()->user()->email_pendiente ? 'Revisar correo' : 'Agregar correo' }}</a>
        </section>
    @endif
