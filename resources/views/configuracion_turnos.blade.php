@extends('layouts.app')
@section('titulo', 'Turnos')

@php
    $admin = auth()->user()->isAdmin();
    $hora = fn (?string $h) => $h === null ? '' : substr($h, 0, 5);
@endphp

@section('contenido')
    @if($admin)
        <p class="fila" style="margin-bottom:16px"><button type="button" class="principal" data-abrir="dialogo-empresa">Agregar empresa</button></p>
    @endif

    @forelse($activas as $empresa)
        <section class="bloque">
            <div class="fila extremos">
                <h2>{{ $empresa->nombre }}</h2>
                @if($admin)
                    <div class="fila">
                        <button type="button" data-nuevo-turno="{{ $empresa->id }}">Agregar turno</button>
                        @if($activas->count() > 1)
                            <button type="button" data-copiar="{{ $empresa->id }}" data-nombre="{{ $empresa->nombre }}">Copiar turnos</button>
                        @endif
                    </div>
                @endif
            </div>
            <div class="rejilla">
                @forelse($empresa->turnos as $turno)
                    <article class="tarjeta {{ $turno->activo ? '' : 'apagada' }}">
                        <div class="fila extremos">
                            <h3>{{ $turno->nombre }}{{ $turno->activo ? '' : ' (desactivado)' }}</h3>
                            <span class="suave">{{ trans_choice('{1} 1 persona|[0,*] :count personas', $turno->trabajadores_count) }}</span>
                        </div>
                        <p class="horario">{{ $hora($turno->hora_entrada) }} a {{ $hora($turno->hora_salida) }}</p>
                        <p class="suave">{{ $turno->descripcion() }}.</p>
                        @if($admin)
                            <div class="fila">
                                <button type="button" data-editar-turno="{{ json_encode([
                                    'id' => $turno->id, 'nombre' => $turno->nombre,
                                    'hora_entrada' => $hora($turno->hora_entrada), 'hora_salida' => $hora($turno->hora_salida),
                                    'extras_hasta' => $hora($turno->extras_hasta),
                                    'tolerancia_min' => $turno->tolerancia_min, 'margen_extra_min' => $turno->margen_extra_min,
                                ]) }}">Editar</button>
                                <button type="button" data-accion="{{ route('turnos.estado', $turno) }}">{{ $turno->activo ? 'Desactivar' : 'Activar' }}</button>
                            </div>
                        @endif
                    </article>
                @empty
                    <p class="suave">Sin turnos. Agrega uno para que sus trabajadores puedan marcar.</p>
                @endforelse
            </div>
            @if($admin)
                <p style="margin-top:12px">
                    <button type="button" class="peligro" data-accion="{{ route('configuracion.turnos.desactivar', $empresa) }}"
                        data-confirmar="¿Desactivar {{ $empresa->nombre }}? Sus trabajadores no podrán marcar. El historial se conserva.">Desactivar empresa</button>
                </p>
            @endif
        </section>
    @empty
        <p class="bloque">Aún no hay empresas activas. Agrega la primera para crear sus turnos.</p>
    @endforelse

    @if($admin && $inactivas->isNotEmpty())
        <details class="bloque">
            <summary>Empresas desactivadas ({{ $inactivas->count() }})</summary>
            @foreach($inactivas as $empresa)
                <div class="fila extremos" style="padding:6px 0">
                    <span>{{ $empresa->nombre }}</span>
                    <button type="button" data-accion="{{ route('configuracion.turnos.reactivar', $empresa) }}">Reactivar</button>
                </div>
            @endforeach
        </details>
    @endif

    @if($admin)
        <dialog id="dialogo-turno">
            <h2 id="titulo-turno">Agregar turno</h2>
            <form id="form-turno" class="campos">
                <input type="hidden" name="id"><input type="hidden" name="empresa_id">
                <label>Nombre <input name="nombre" maxlength="60" required placeholder="Ej: Noche"></label>
                <div class="campos dos">
                    <label>Entrada <input type="time" name="hora_entrada" required></label>
                    <label>Salida <input type="time" name="hora_salida" required></label>
                </div>
                <label>Horas extra hasta <input type="time" name="extras_hasta"><small>Déjalo vacío si el turno no tiene horas extra.</small></label>
                <p id="vista-previa" class="vista-previa" aria-live="polite">Completa entrada y salida.</p>
                <details>
                    <summary>Avanzado</summary>
                    <div class="campos dos">
                        <label>Tolerancia (min) <input type="number" name="tolerancia_min" min="0" max="240" value="30" required><small>Antes y después de cada rango.</small></label>
                        <label>Margen de hora extra (min) <input type="number" name="margen_extra_min" min="0" max="59" value="10" required><small>Con 10, marcar 50 minutos cuenta 1 hora.</small></label>
                    </div>
                </details>
                <p class="error" role="alert"></p>
                <div class="fila"><button class="principal" type="submit">Guardar turno</button><button type="button" data-cerrar>Cancelar</button></div>
            </form>
        </dialog>

        <dialog id="dialogo-empresa">
            <h2>Agregar empresa</h2>
            <form id="form-empresa" class="campos">
                <label>Nombre <input name="nombre_empresa" maxlength="255" required autocomplete="off"><small>Se crea con turnos Día y Noche, que puedes editar.</small></label>
                <p class="error" role="alert"></p>
                <div class="fila"><button class="principal" type="submit">Agregar empresa</button><button type="button" data-cerrar>Cancelar</button></div>
            </form>
        </dialog>

        <dialog id="dialogo-copiar">
            <h2>Copiar turnos a <span id="destino-copia"></span></h2>
            <form id="form-copiar" class="campos">
                <input type="hidden" name="destino_id">
                <label>Desde
                    <select name="origen_id" required>
                        @foreach($activas as $empresa)<option value="{{ $empresa->id }}">{{ $empresa->nombre }}</option>@endforeach
                    </select>
                    <small>Los turnos con el mismo nombre no se reemplazan.</small>
                </label>
                <p class="error" role="alert"></p>
                <div class="fila"><button class="principal" type="submit">Copiar turnos</button><button type="button" data-cerrar>Cancelar</button></div>
            </form>
        </dialog>
    @endif
@endsection

@if($admin)
    @push('scripts')
        <script src="{{ asset('js/turnos.js') }}?v={{ filemtime(public_path('js/turnos.js')) }}"></script>
    @endpush
@endif
