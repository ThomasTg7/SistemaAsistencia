@extends('layouts.app')
@section('titulo', 'Inicio')

@php
    $saludo = match (true) { $ahora->hour < 5 => 'Buenas noches', $ahora->hour < 12 => 'Buenos días', $ahora->hour < 20 => 'Buenas tardes', default => 'Buenas noches' };
    $adentro = $tablero->adentro();
@endphp

@section('contenido')
<div class="inicio">
    <div class="saludo">
        <img class="logo" src="{{ asset('img/logo.png') }}" alt="AGROPLUS">
        <div><h1>{{ $saludo }}</h1><p>{{ $ahora->locale('es')->isoFormat('dddd D [de] MMMM') }}</p></div>
    </div>
    <nav class="botonera" aria-label="Secciones">
        <a class="principal" href="{{ route('asistencia.index') }}"><x-icono nombre="marcar"/>Marcar asistencia</a>
        <a href="{{ route('trabajadores.index') }}"><x-icono nombre="personas"/>Personas</a>
        <a href="{{ route('historial.index') }}"><x-icono nombre="historial"/>Historial</a>
        @if(auth()->user()->isAdmin())<a href="{{ route('configuracion.turnos.index') }}"><x-icono nombre="turnos"/>Turnos</a>@endif
        <a href="{{ route('cuenta') }}"><x-icono nombre="cuenta"/>Mi cuenta</a>
    </nav>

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
                    @if($faltan > 0)
                        <a class="{{ $fila->empezo ? 'alerta' : '' }}" href="{{ route('trabajadores.index', ['empresa_id' => $fila->turno->empresa_id, 'estado' => 'falta']) }}"><span class="num">{{ $faltan }}</span>{{ $fila->empezo ? 'sin ingreso' : 'por llegar' }}</a>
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
</div>
@endsection
