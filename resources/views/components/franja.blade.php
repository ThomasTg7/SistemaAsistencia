{{-- Barra de un turno o jornada. Las horas son números del eje: ver EjeTurnos::hora(). --}}
@props(['eje', 'desde', 'hasta' => null, 'extra' => null, 'ahora' => null, 'texto' => ''])
@php($ancho = fn ($a, $b) => max(0, $eje->x($b) - $eje->x($a)))
<span class="franja" role="img" aria-label="{{ $texto }}">
    <span class="riel"></span>
    @if($hasta === null)
        <span class="tramo falta" style="left:{{ $eje->x($desde) }}%;width:{{ $ancho($desde, $desde + 3) }}%"></span>
    @else
        <span class="tramo {{ $extra > $hasta ? 'sigue' : '' }}" style="left:{{ $eje->x($desde) }}%;width:{{ $ancho($desde, $hasta) }}%"></span>
        @if($extra > $hasta)<span class="tramo extra" style="left:{{ $eje->x($hasta) }}%;width:{{ $ancho($hasta, $extra) }}%"></span>@endif
    @endif
    <span class="media" style="left:{{ $eje->x(24) }}%"></span>
    @if($ahora !== null)<span class="ahora" style="left:{{ $eje->x($ahora) }}%"></span>@endif
</span>
