{{-- Se carga dentro de Personas. --}}
@php($admin = auth()->user()->isAdmin())
<article class="ficha">
    <div class="cab">
        <a class="volver" href="#">Volver a personas</a>
        <h2>{{ $persona->nombre_completo }}</h2>
        <p>{{ ! $persona->activo ? 'Inactivo' : ($estado === null ? 'Fuera de turno' : ($estado[0] === 'adentro' ? 'Trabajando desde las '.substr($estado[1], -5) : $estado[1])) }}</p>
    </div>
    <div class="cuerpo">
        <div class="credencial">
            <img src="{{ route('trabajadores.qr', $persona) }}" alt="QR de {{ $persona->nombre_completo }}" width="190" height="190">
            <div>
                <a class="b" href="{{ route('trabajadores.qr', $persona) }}" download="{{ $persona->rut }} {{ $persona->nombre_completo }}.png">Descargar QR</a>
                @if($admin)
                    <button type="button" class="b claro" data-editar-persona="{{ json_encode($persona->only([
                        'id', 'nombres', 'apellidos', 'rut', 'empresa_id', 'turno_id', 'numero_contacto', 'domicilio',
                        'banco', 'tipo_cuenta', 'numero_cuenta', 'afp', 'sistema_salud',
                    ]) + ['fecha_ingreso' => substr($persona->fecha_ingreso, 0, 10)]) }}"
                        @if($persona->periodosActividad->first()?->fecha_retiro !== null) data-ingreso-cerrado @endif>Editar datos</button>
                @endif
            </div>
        </div>

        <dl class="datos">
            <dt>RUT</dt><dd>{{ $persona->rut }}</dd>
            <dt>Empresa</dt><dd>{{ $persona->empresa->nombre }}</dd>
            <dt>Turno</dt><dd>{{ $persona->turnoHabitual?->nombre ?? 'Sin turno' }}@if($persona->turnoHabitual), {{ substr($persona->turnoHabitual->hora_entrada, 0, 5) }} a {{ substr($persona->turnoHabitual->hora_salida, 0, 5) }}@endif</dd>
            <dt>Ingresó</dt><dd>{{ \Carbon\CarbonImmutable::parse($persona->fecha_ingreso)->format('d/m/Y') }}</dd>
            @foreach(['Teléfono' => $persona->numero_contacto, 'Domicilio' => $persona->domicilio, 'Banco' => $persona->banco, 'Cuenta' => trim($persona->tipo_cuenta.' '.$persona->numero_cuenta), 'AFP' => $persona->afp, 'Salud' => $persona->sistema_salud] as $nombre => $valor)
                @if($valor)<dt>{{ $nombre }}</dt><dd>{{ $valor }}</dd>@endif
            @endforeach
        </dl>

        @if($persona->periodosActividad->count() > 1 || ! $persona->activo)
            <section>
                <h3>Períodos de actividad</h3>
                <ul class="lista-simple">
                    @foreach($persona->periodosActividad as $periodo)
                        <li>Desde el {{ $periodo->fecha_ingreso->format('d/m/Y') }}{{ $periodo->fecha_retiro ? ' hasta el '.$periodo->fecha_retiro->format('d/m/Y') : ' · Vigente' }}</li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if($cambios->isNotEmpty())
            <section>
                <h3>Cambios de turno por un día</h3>
                <ul class="lista-simple">
                    @foreach($cambios as $cambio)
                        <li><span>{{ ucfirst($cambio->fecha->locale('es')->isoFormat('dddd D [de] MMMM')) }}: {{ $cambio->turno->nombre }}</span>
                            @if($admin)<button type="button" class="enlace rojo" data-quitar-cambio="{{ route('trabajadores.cambios.destroy', [$persona, $cambio->id]) }}">Quitar</button>@endif</li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if($admin && $persona->activo && $persona->empresa->is_active)
            <details class="franja-boton">
                <summary class="b claro" style="width:100%">Cambiar turno solo por un día</summary>
                <form class="campos" data-cambio-turno="{{ route('trabajadores.cambios.store', $persona) }}">
                    <div class="dos">
                        <label>Día <input type="date" name="fecha" required min="{{ \App\Asistencia\TurnoVigente::hoy() }}"></label>
                        <label>Turno <select name="turno_id" required>@foreach($turnos as $turno)<option value="{{ $turno->id }}">{{ $turno->nombre }}</option>@endforeach</select></label>
                    </div>
                    <p class="error" role="alert"></p>
                    <button type="submit" class="b">Guardar cambio</button>
                </form>
            </details>
        @endif

        @if($admin)
            <details class="franja-boton">
                <summary class="b claro" style="width:100%">{{ $persona->activo ? 'Dar de baja' : 'Reactivar' }}</summary>
                <form class="campos" data-estado-persona="{{ route($persona->activo ? 'trabajadores.baja' : 'trabajadores.reactivar', $persona) }}">
                    @if($persona->activo)
                        <p>La persona quedará fuera del marcaje y de los faltantes. Conservará sus jornadas, su RUT y su credencial.</p>
                        @if($cambios->isNotEmpty())
                            <label><input type="checkbox" name="confirmar_cambios" value="{{ $cambios->count() }}" required> Revisé los cambios de turno programados. Se conservarán para sus fechas si la persona vuelve a estar activa.</label>
                        @endif
                    @else
                        <p>La persona recuperará el acceso al marcaje con su mismo RUT y comenzará un nuevo período de actividad.</p>
                        <label>Fecha de reingreso <input type="date" name="fecha_ingreso" required value="{{ max(AppAsistenciaTurnoVigente::hoy(), $persona->periodosActividad->last()->fecha_retiro->toDateString()) }}" min="{{ $persona->periodosActividad->last()->fecha_retiro->toDateString() }}"></label>
                    @endif
                    <p class="error" role="alert"></p>
                    <a data-resolver href="{{ $urlResolver ?? '#' }}" @if($urlResolver === null) hidden @endif>Resolver jornadas sin salida</a>
                    <button type="submit" class="b {{ $persona->activo ? 'peligro' : '' }}" @disabled($urlResolver !== null)>{{ $persona->activo ? 'Confirmar baja' : 'Confirmar reactivación' }}</button>
                </form>
            </details>
        @endif

        <section>
            <h3>Últimos días</h3>
            @forelse($jornadas as $jornada)
                <div class="dia-ficha">
                    <div class="t"><span>{{ ucfirst($jornada->fecha->locale('es')->isoFormat('dddd D')) }}</span>
                        <span class="{{ $jornada->salida_at || $jornada->estado($ahora)->value === 'en_curso' ? 'suave' : 'alerta' }}">{{ $jornada->ingreso_at->format('H:i') }}{{ $jornada->salida_at ? ' a '.($jornada->horas_extra > 0 ? $jornada->extra_at : $jornada->salida_at)->format('H:i') : ($jornada->estado($ahora)->value === 'en_curso' ? ', trabajando' : ', falta la salida') }}</span></div>
                    <x-franja-jornada :eje="$eje" :jornada="$jornada" :ahora="$ahora"/>
                </div>
            @empty
                <p class="suave">Todavía no marca asistencia.</p>
            @endforelse
            @if($jornadas->isNotEmpty())
                <x-horas :eje="$eje"/>
                <p style="margin-top:10px"><a href="{{ route('historial.index', ['rut' => $persona->rut]) }}">Ver todo su historial</a></p>
            @endif
        </section>
    </div>
</article>
