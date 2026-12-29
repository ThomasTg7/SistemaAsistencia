{{-- Se carga dentro de Personas. --}}
@php($usuario = auth()->user())
<article class="ficha">
    <div class="cab">
        <a class="volver" href="#">Volver a personas</a>
        <h2>{{ $persona->nombre_completo }}</h2>
        @if(! $persona->activo || $usuario->can('asistencia.faltantes'))
            <p>{{ ! $persona->activo ? 'Inactivo' : ($estado === null ? 'Fuera de turno' : ($estado[0] === 'adentro' ? 'Trabajando desde las '.substr($estado[1], -5) : $estado[1])) }}</p>
        @endif
    </div>
    <div class="cuerpo">
        <div class="credencial">
            @can('personas.credenciales')
            <img src="{{ route('trabajadores.qr', $persona) }}" alt="QR de {{ $persona->nombre_completo }}" width="190" height="190">
            @endcan
            <div>
                @can('personas.credenciales')
                    <a class="b" href="{{ route('trabajadores.qr', ['trabajador' => $persona, 'descargar' => 1]) }}" download="{{ $persona->rut }} {{ $persona->nombre_completo }}.png">Descargar QR</a>
                @endcan
                @can('personas.editar')
                    @php($camposEdicion = ['id', 'nombres', 'apellidos', 'rut'])
                    @can('personas.datos_privados')
                        @php($camposEdicion = [...$camposEdicion, ...\App\Models\Trabajador::CAMPOS_PRIVADOS])
                    @endcan
                    <button type="button" class="b claro" data-editar-persona="{{ json_encode($persona->only($camposEdicion) + ['fecha_ingreso' => substr($persona->fecha_ingreso, 0, 10)]) }}"
                        @if($persona->periodosActividad->first()?->fecha_retiro !== null) data-ingreso-cerrado @endif>Editar datos</button>
                @endcan
            </div>
        </div>

        <dl class="datos">
            <dt>RUT</dt><dd>{{ $persona->rut }}</dd>
            <dt>Empresa</dt><dd>{{ $persona->empresa->nombre }}</dd>
            <dt>Turno</dt><dd>{{ $persona->turnoHabitual?->nombre ?? 'Sin turno' }}@if($persona->turnoHabitual), {{ substr($persona->turnoHabitual->hora_entrada, 0, 5) }} a {{ substr($persona->turnoHabitual->hora_salida, 0, 5) }}@endif</dd>
            <dt>Ingresó</dt><dd>{{ \Carbon\CarbonImmutable::parse($persona->fecha_ingreso)->format('d/m/Y') }}</dd>
            @can('personas.datos_privados')
                @foreach(['Teléfono' => $persona->numero_contacto, 'Domicilio' => $persona->domicilio, 'Banco' => $persona->banco, 'Cuenta' => trim($persona->tipo_cuenta.' '.$persona->numero_cuenta), 'AFP' => $persona->afp, 'Salud' => $persona->sistema_salud] as $nombre => $valor)
                    @if($valor)<dt>{{ $nombre }}</dt><dd>{{ $valor }}</dd>@endif
                @endforeach
            @endcan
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
                            @can('personas.turnos')<button type="button" class="enlace rojo" data-quitar-cambio="{{ route('trabajadores.cambios.destroy', [$persona, $cambio->id]) }}">Quitar</button>@endcan</li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if($usuario->can('personas.turnos') && $persona->empresa->is_active && $turnos->isNotEmpty())
            <details class="franja-boton">
                <summary class="b claro" style="width:100%">Cambiar turno habitual</summary>
                <form class="campos" data-turno-habitual="{{ route('trabajadores.turno.habitual', $persona) }}">
                    <label>Turno <select name="turno_id" required>@foreach($turnos as $turno)<option value="{{ $turno->id }}" @selected($turno->id === $persona->turno_id)>{{ $turno->nombre }}</option>@endforeach</select></label>
                    <p class="error" role="alert"></p>
                    <button type="submit" class="b">Guardar turno habitual</button>
                </form>
            </details>
        @endif

        @if($usuario->can('personas.turnos') && $persona->activo && $persona->empresa->is_active && $turnos->contains(fn ($turno) => $turno->id !== $persona->turno_id))
            <details class="franja-boton">
                <summary class="b claro" style="width:100%">Cambiar turno solo por un día</summary>
                <form class="campos" data-cambio-turno="{{ route('trabajadores.cambios.store', $persona) }}">
                    <div class="dos">
                        <label>Día <input type="date" name="fecha" required min="{{ \App\Asistencia\TurnoVigente::hoy() }}"></label>
                        <label>Turno <select name="turno_id" required>@foreach($turnos->where('id', '!=', $persona->turno_id) as $turno)<option value="{{ $turno->id }}">{{ $turno->nombre }}</option>@endforeach</select></label>
                    </div>
                    <p class="error" role="alert"></p>
                    <button type="submit" class="b">Guardar cambio</button>
                </form>
            </details>
        @endif

        @if($destinos->contains(fn ($empresa) => $empresa->turnos->isNotEmpty()))
            <details class="franja-boton">
                <summary class="b claro" style="width:100%">Trasladar a otra empresa</summary>
                <form class="campos" data-trasladar-persona="{{ route('trabajadores.trasladar', $persona) }}">
                    <label>Empresa
                        <select name="empresa_id" required>
                            <option value="">Elige una empresa</option>
                            @foreach($destinos as $destino)
                                @if($destino->turnos->isNotEmpty())<option value="{{ $destino->id }}">{{ $destino->nombre }}</option>@endif
                            @endforeach
                        </select>
                    </label>
                    <label>Turno de destino
                        <select name="turno_id" required>
                            <option value="">Elige un turno</option>
                            @foreach($destinos as $destino)
                                @foreach($destino->turnos as $turno)<option value="{{ $turno->id }}" data-empresa="{{ $destino->id }}" hidden disabled>{{ $turno->nombre }}</option>@endforeach
                            @endforeach
                        </select>
                    </label>
                    <p>Las jornadas conservan la empresa y el horario registrados. Los cambios de turno futuros incompatibles se cancelarán al confirmar.</p>
                    <label class="casilla" data-confirmar-cambios hidden><input type="checkbox" name="confirmar_cambios" disabled> <span>Confirmo la cancelación de los <b></b> cambios incompatibles.</span></label>
                    <p class="error" role="alert"></p>
                    <a data-resolver href="#" hidden>Resolver jornadas sin salida</a>
                    <button type="submit" class="b">Confirmar traslado</button>
                </form>
            </details>
        @endif

        @can('personas.estado')
            <details class="franja-boton">
                <summary class="b claro" style="width:100%">{{ $persona->activo ? 'Dar de baja' : 'Reactivar' }}</summary>
                <form class="campos" data-estado-persona="{{ route($persona->activo ? 'trabajadores.baja' : 'trabajadores.reactivar', $persona) }}">
                    @if($persona->activo)
                        <p>La persona quedará fuera del marcaje y de los faltantes. Conservará sus jornadas, su RUT y su credencial.</p>
                        @if($hayJornadasSinSalida)
                            <p class="suave">Hay jornadas sin salida registrada. Puedes confirmar la baja sin modificarlas.
                                @if($urlResolver)<a href="{{ $urlResolver }}">Ver jornadas</a>@endif
                            </p>
                        @endif
                        @if($cambiosFuturos > 0)
                            <label class="casilla"><input type="checkbox" name="confirmar_cambios" value="{{ $cambiosFuturos }}" required> Confirmo la baja con {{ $cambiosFuturos }} cambios de turno programados. Se conservarán para sus fechas si la persona vuelve a estar activa.</label>
                        @endif
                    @else
                        <p>La persona recuperará el acceso al marcaje con su mismo RUT y comenzará un nuevo período de actividad.</p>
                        <label>Fecha de reingreso <input type="date" name="fecha_ingreso" required value="{{ max(\App\Asistencia\TurnoVigente::hoy(), $persona->periodosActividad->last()->fecha_retiro->toDateString()) }}" min="{{ $persona->periodosActividad->last()->fecha_retiro->toDateString() }}" max="{{ \App\Personas\ReglasPersona::limitesIngreso()[1] }}"></label>
                    @endif
                    <p class="error" role="alert"></p>
                    <button type="submit" class="b {{ $persona->activo ? 'peligro' : '' }}">{{ $persona->activo ? 'Confirmar baja' : 'Confirmar reactivación' }}</button>
                </form>
            </details>
        @endcan

        @can('historial.ver')
        <section>
            <h3>Últimos días</h3>
            @forelse($jornadas as $jornada)
                <div class="dia-ficha">
                    <div class="t"><span>{{ ucfirst($jornada->fecha->locale('es')->isoFormat('dddd D')) }}</span>
                        <span class="{{ $jornada->salida_at || $jornada->estado($ahora)->value === 'en_curso' ? 'suave' : 'alerta' }}">{{ $jornada->ingreso_at->format('H:i') }}{{ $jornada->salida_at ? ' a '.$jornada->salida_at->max($jornada->extra_at ?? $jornada->salida_at)->format('H:i') : ($jornada->estado($ahora)->value === 'en_curso' ? ', trabajando' : ', falta la salida') }}</span></div>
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
        @endcan
    </div>
</article>
