@extends('layouts.app')
@section('titulo', 'Turnos')

@php
    $administrarEmpresas = auth()->user()->can('administrar');
    $gestionarTurnos = auth()->user()->can('turnos.gestionar');
    $hora = fn (?string $h) => $h === null ? '' : substr($h, 0, 5);
    $numero = fn ($momento) => $momento === null ? null : \App\Asistencia\EjeTurnos::hora($fecha, $momento);
@endphp

@section('clase', 'pagina-horarios')
@section('contenido')
    <div class="tope">
        <h1>Turnos</h1>
        @if($administrarEmpresas)<button type="button" class="b" data-abrir="dialogo-empresa">Agregar empresa</button>@endif
    </div>
    <div class="leyenda" aria-hidden="true"><span><i></i>Turno</span><span><i class="x"></i>Horas extra</span></div>

    @forelse($activas as $empresa)
        <section class="empresa">
            <div class="t">
                <h2>{{ $empresa->nombre }}</h2>
                @if($gestionarTurnos)<button type="button" class="b claro" data-nuevo-turno="{{ $empresa->id }}">Agregar turno</button>@endif
            </div>
            <div class="turnos">
                @forelse($empresa->turnos as $turno)
                    @php($h = $turno->horarioPara($fecha))
                    <{{ $gestionarTurnos ? 'button type=button' : 'div' }} class="turno {{ $turno->activo ? '' : 'apagado' }}" @if($gestionarTurnos) data-editar-turno="{{ json_encode([
                        'id' => $turno->id, 'nombre' => $turno->nombre, 'activo' => $turno->activo,
                        'hora_entrada' => $hora($turno->hora_entrada), 'hora_salida' => $hora($turno->hora_salida),
                        'extras_hasta' => $hora($turno->extras_hasta),
                        'tolerancia_min' => $turno->tolerancia_min, 'margen_extra_min' => $turno->margen_extra_min,
                    ]) }}" @endif>
                        <span class="arriba">
                            <b>{{ $turno->nombre }}{{ $turno->activo ? '' : ' (desactivado)' }}</b>
                            <span class="num">{{ $hora($turno->hora_entrada) }} a {{ $hora($turno->hora_salida) }}</span>
                            <span class="suave">@can('personas.ver'){{ trans_choice('{1} 1 persona|[0,*] :count personas', $turno->trabajadores_count) }} · @endcan{{ $turno->extras_hasta ? 'Extras hasta las '.$hora($turno->extras_hasta) : 'Sin horas extra' }}</span>
                        </span>
                        <span>
                            <x-franja :eje="$eje" :desde="$numero($h->inicio)" :hasta="$numero($h->fin)" :extra="$numero($h->extrasHasta)" :texto="$turno->descripcion()"/>
                            <x-horas :eje="$eje" :cada="8"/>
                        </span>
                    </{{ $gestionarTurnos ? 'button' : 'div' }}>
                @empty
                    <p class="vacio">Sin turnos. Agrega uno para que sus trabajadores puedan marcar.</p>
                @endforelse
            </div>
            @if($administrarEmpresas || $gestionarTurnos)
                <div class="opciones">
                    @if($gestionarTurnos && $activas->count() > 1)<button type="button" class="enlace" data-copiar="{{ $empresa->id }}" data-nombre="{{ $empresa->nombre }}">Copiar turnos de otra empresa</button>@endif
                    @if($administrarEmpresas)
                        <button type="button" class="enlace" data-renombrar-empresa="{{ route('configuracion.turnos.empresa.editar', $empresa) }}" data-nombre="{{ $empresa->nombre }}">Editar nombre</button>
                        <button type="button" class="enlace rojo" data-baja-empresa="{{ route('configuracion.turnos.baja', $empresa) }}"
                            data-confirmar-baja="{{ route('configuracion.turnos.desactivar', $empresa) }}" data-nombre="{{ $empresa->nombre }}">Desactivar empresa</button>
                    @endif
                </div>
            @endif
        </section>
    @empty
        <p class="vacio">Aún no hay empresas activas. Agrega la primera para crear sus turnos.</p>
    @endforelse

    @if($administrarEmpresas && $inactivas->isNotEmpty())
        <details class="desactivadas desplegable">
            <summary>Empresas desactivadas ({{ $inactivas->count() }})</summary>
            <ul>
                @foreach($inactivas as $empresa)
                    <li>
                        <span>{{ $empresa->nombre }}</span>
                        <button type="button" class="enlace" data-renombrar-empresa="{{ route('configuracion.turnos.empresa.editar', $empresa) }}" data-nombre="{{ $empresa->nombre }}">Editar nombre</button>
                        <button type="button" class="b claro" data-accion="{{ route('configuracion.turnos.reactivar', $empresa) }}">Reactivar</button>
                    </li>
                @endforeach
            </ul>
        </details>
    @endif

    @if($gestionarTurnos)
        <dialog id="dialogo-turno">
            <h2 id="titulo-turno">Agregar turno</h2>
            <form id="form-turno" class="campos">
                <input type="hidden" name="id"><input type="hidden" name="empresa_id">
                <div id="vista-franja"></div>
                <p id="vista-previa" class="frase" aria-live="polite">Completa entrada y salida.</p>
                <label>Nombre <input name="nombre" maxlength="60" required placeholder="Ej: Noche" autocomplete="off"></label>
                <div class="tres">
                    <label>Entrada <input type="time" name="hora_entrada" required></label>
                    <label>Salida <input type="time" name="hora_salida" required></label>
                    <label>Extra hasta <input type="time" name="extras_hasta"></label>
                </div>
                <p class="suave">Deja «Extra hasta» vacío si el turno no tiene horas extra.</p>
                <details class="desplegable">
                    <summary>Tolerancia y horas extra</summary>
                    <div class="campos">
                        <label>Tolerancia en minutos <input type="number" name="tolerancia_min" min="0" max="240" value="30" required><small>Se puede marcar esos minutos antes y después de cada rango.</small></label>
                        <label>Margen de hora extra en minutos <input type="number" name="margen_extra_min" min="0" max="59" value="10" required><small>Con 10, marcar 50 minutos cuenta 1 hora.</small></label>
                    </div>
                </details>
                <p class="error" role="alert"></p>
                <div class="guardar"><button class="b" type="submit">Guardar turno</button><button type="button" class="b claro" data-cerrar>Cancelar</button></div>
                <button type="button" class="enlace rojo" id="estado-turno">Desactivar turno</button>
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
                <div class="guardar"><button class="b" type="submit">Copiar turnos</button><button type="button" class="b claro" data-cerrar>Cancelar</button></div>
            </form>
        </dialog>
    @endif

    @if($administrarEmpresas)
        <dialog id="dialogo-empresa">
            <h2>Agregar empresa</h2>
            <form id="form-empresa" class="campos">
                <label>Nombre <input name="nombre_empresa" maxlength="255" required autocomplete="off"><small>Se crea con turnos Día y Noche, que puedes editar.</small></label>
                <p class="error" role="alert"></p>
                <div class="guardar"><button class="b" type="submit">Agregar empresa</button><button type="button" class="b claro" data-cerrar>Cancelar</button></div>
            </form>
        </dialog>

        <dialog id="dialogo-renombrar-empresa">
            <h2>Editar nombre de la empresa</h2>
            <form id="form-renombrar-empresa" class="campos">
                <label>Nombre <input name="nombre_empresa" maxlength="255" required autocomplete="off"></label>
                <p class="suave">El nombre corregido también aparecerá en las consultas históricas.</p>
                <p class="error" role="alert"></p>
                <div class="guardar"><button class="b" type="submit">Guardar nombre</button><button type="button" class="b claro" data-cerrar>Cancelar</button></div>
            </form>
        </dialog>

        <dialog id="dialogo-baja-empresa">
            <h2>Desactivar <span id="empresa-baja"></span></h2>
            <form id="form-baja-empresa" class="campos">
                <p id="efecto-baja-empresa" role="status"></p>
                <details id="cambios-baja-empresa" class="desplegable" hidden>
                    <summary>Ver los cambios de turno programados</summary>
                    <ul class="lista-simple"></ul>
                </details>
                <label id="revision-baja-empresa" class="casilla" hidden>
                    <input type="checkbox" name="confirmar_cambios" disabled>
                    Revisé los cambios de turno programados. Se conservarán y podrán aplicarse si la empresa vuelve a estar activa.
                </label>
                <p class="error" role="alert"></p>
                <a id="resolver-baja-empresa" href="#" hidden>Resolver jornadas sin salida</a>
                <div class="guardar"><button class="b peligro" type="submit" disabled>Confirmar baja</button><button type="button" class="b claro" data-cerrar>Cancelar</button></div>
            </form>
        </dialog>
    @endif
@endsection

@if($administrarEmpresas || $gestionarTurnos)
    @push('scripts')
        <x-script nombre="turnos"/>
    @endpush
@endif
