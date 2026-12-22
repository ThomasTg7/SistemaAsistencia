@props(['eje', 'jornada', 'ahora'])
@php
    $dia = $jornada->fecha->toDateString();
    $hora = fn ($momento) => $momento === null ? null : \App\Asistencia\EjeTurnos::hora($dia, $momento);
    $enCurso = $jornada->salida_at === null && $jornada->estado($ahora) === \App\Asistencia\EstadoJornada::EnCurso;
    $texto = $jornada->ingreso_at->format('H:i').($jornada->salida_at ? ' a '.$jornada->salida_at->format('H:i') : ', sin salida');
@endphp
<x-franja :eje="$eje" :desde="$hora($jornada->ingreso_at)" :hasta="$enCurso ? $hora($ahora) : $hora($jornada->salida_at)"
    :extra="$jornada->horas_extra > 0 ? $hora($jornada->extra_at) : null" :ahora="$enCurso ? $hora($ahora) : null" :texto="$texto"/>
