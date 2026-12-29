{{-- Hora del envío diario, con la recomendada según el último turno en cerrar. --}}
@props(['valor', 'recomendada'])
<div class="hora-envio">
    <label>Hora de envío · Santiago de Chile <input type="time" name="hora" value="{{ $valor }}" {{ $attributes }}></label>
    @if($recomendada)
        @php($turno = $recomendada['turno'])
        <p class="suave">Recomendada: <button type="button" class="enlace" data-usar-hora="{{ $recomendada['hora'] }}">usar {{ $recomendada['hora'] }}</button>.
            El último turno en cerrar es {{ $turno->nombre }}: {{ $turno->extras_hasta ? 'extras hasta las '.substr($turno->extras_hasta, 0, 5) : 'salida a las '.substr($turno->hora_salida, 0, 5) }}, más {{ $turno->tolerancia_min }} min de tolerancia. Si eliges una hora anterior, el envío espera a que cierre.</p>
    @endif
</div>
