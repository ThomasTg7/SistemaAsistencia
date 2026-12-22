@props(['eje', 'cada' => 4])
<span class="horas" aria-hidden="true">@foreach($eje->etiquetas($cada) as $h => $texto)<span @if($h % 8) class="fina" @endif style="left:{{ $eje->x($h) }}%">{{ $texto }}</span>@endforeach</span>
