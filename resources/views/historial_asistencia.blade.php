@extends('layouts.app')
@section('titulo', 'Historial')

@php
    $admin = auth()->user()->isAdmin();
    $valor = fn (string $campo) => $filtros[$campo] ?? '';
    $nombresCampo = ['ingreso' => 'Ingreso', 'salida' => 'Salida', 'horas_extras' => 'Extra'];
@endphp

@section('contenido')
    @if($errors->any())<p class="bloque error" role="alert">{{ implode(' ', $errors->all()) }}</p>@endif

    <form method="GET" action="{{ route('historial.index') }}" class="bloque">
        <div class="filtros">
            <label>RUT o nombre <input name="rut" maxlength="60" value="{{ $valor('rut') }}" autocomplete="off"></label>
            <label>Empresa
                <select name="empresa_id">
                    <option value="">Todas</option>
                    @foreach($empresas as $empresa)<option value="{{ $empresa->id }}" @selected($valor('empresa_id') == $empresa->id)>{{ $empresa->nombre }}</option>@endforeach
                </select>
            </label>
            <label>Turno
                <select name="turno_id">
                    <option value="">Todos</option>
                    @foreach($empresas as $empresa)
                        <optgroup label="{{ $empresa->nombre }}">
                            @foreach($empresa->turnos as $turno)<option value="{{ $turno->id }}" @selected($valor('turno_id') == $turno->id)>{{ $empresa->nombre }}: {{ $turno->nombre }}</option>@endforeach
                        </optgroup>
                    @endforeach
                </select>
            </label>
            <label>Desde <input type="date" name="desde" value="{{ $valor('desde') }}"></label>
            <label>Hasta <input type="date" name="hasta" value="{{ $valor('hasta') }}"></label>
            <label>Estado
                <select name="estado">
                    <option value="">Todos</option>
                    @foreach($estados as $estado)<option value="{{ $estado->value }}" @selected($valor('estado') === $estado->value)>{{ $estado->etiqueta() }}</option>@endforeach
                </select>
            </label>
        </div>
        <div class="fila" style="margin-top:14px">
            <button type="submit" class="principal">Buscar</button>
            @if($filtros)<a class="boton" href="{{ route('historial.index') }}">Quitar filtros</a>@endif
            @if($admin)<a class="boton" href="{{ route('historial.excel', $filtros) }}">Descargar Excel</a>@endif
        </div>
    </form>

    <dl class="totales">
        <div><dt>Jornadas</dt><dd>{{ $totales['jornadas'] }}</dd></div>
        <div><dt>Completas</dt><dd>{{ $totales['completas'] }}</dd></div>
        <div><dt>Horas extra</dt><dd>{{ $totales['horas_extra'] }}</dd></div>
        <div><dt>Por revisar</dt><dd>{{ $totales['por_revisar'] }}</dd></div>
    </dl>

    @if($jornadas->isEmpty())
        <p class="bloque">No hay jornadas con estos filtros.</p>
    @else
        <table class="tabla">
            <thead><tr><th>Persona</th><th>Turno</th><th>Día</th><th>Ingreso</th><th>Salida</th><th>Extra</th><th>Horas extra</th><th>Estado</th>@if($admin)<th><span class="solo-lector">Acciones</span></th>@endif</tr></thead>
            <tbody>
                @foreach($jornadas as $jornada)
                    @php
                        $estado = $jornada->estado($ahora);
                        $persona = $jornada->trabajador->apellidos.', '.$jornada->trabajador->nombres;
                    @endphp
                    <tr>
                        <td class="celda-persona"><strong>{{ $persona }}</strong><small>{{ $jornada->trabajador->rut }}</small></td>
                        <td data-nombre="Turno">{{ $jornada->turno->nombre }}<small>{{ $jornada->empresa->nombre }}</small></td>
                        <td data-nombre="Día">{{ $jornada->fecha->format('d/m/Y') }}</td>
                        @foreach(['Ingreso' => $jornada->ingreso_at, 'Salida' => $jornada->salida_at, 'Extra' => $jornada->extra_at] as $nombre => $hora)
                            <td class="celda-hora" data-nombre="{{ $nombre }}">{{ $hora?->format('H:i') ?? '–' }}
                                @if($hora && $hora->toDateString() !== $jornada->fecha->toDateString())<small>del {{ $hora->format('d/m') }}</small>@endif
                                @if($nombre === 'Salida' && $jornada->salida_automatica)<small>automática</small>@endif
                            </td>
                        @endforeach
                        <td data-nombre="Horas extra">{{ $jornada->horas_extra }}</td>
                        <td data-nombre="Estado"><span class="estado estado-{{ $estado->value }}">{{ $estado->etiqueta() }}</span></td>
                        @if($admin)
                            <td><button type="button" data-corregir="{{ json_encode([
                                'id' => $jornada->id, 'persona' => $persona, 'dia' => $jornada->fecha->format('d/m/Y'),
                                'ingreso' => $jornada->ingreso_at?->format('Y-m-d\TH:i') ?? '',
                                'salida' => $jornada->salida_at?->format('Y-m-d\TH:i') ?? '',
                                'extra' => $jornada->extra_at?->format('Y-m-d\TH:i') ?? '',
                                'tieneExtras' => $jornada->extras_hasta !== null,
                            ]) }}">Corregir</button></td>
                        @endif
                    </tr>
                    @if($jornada->correcciones->isNotEmpty())
                        <tr class="fila-cambios"><td colspan="{{ $admin ? 9 : 8 }}">
                            <details><summary>Cambios realizados ({{ $jornada->correcciones->count() }})</summary>
                                <ul>
                                    @foreach($jornada->correcciones as $c)
                                        <li>{{ $nombresCampo[$c->campo] ?? $c->campo }}: {{ $c->valor_anterior?->format('d/m H:i') ?? 'sin hora' }} cambió a {{ $c->valor_nuevo?->format('d/m H:i') ?? 'sin hora' }}. Motivo: {{ $c->motivo }}. Por {{ $c->usuario }}.</li>
                                    @endforeach
                                </ul>
                            </details>
                        </td></tr>
                    @endif
                @endforeach
            </tbody>
        </table>
        @if($jornadas->hasPages())
            <nav class="fila extremos paginas" aria-label="Páginas">
                @if($jornadas->onFirstPage())<span></span>@else<a class="boton" href="{{ $jornadas->previousPageUrl() }}">Anterior</a>@endif
                <span>Página {{ $jornadas->currentPage() }} de {{ $jornadas->lastPage() }}</span>
                @if($jornadas->hasMorePages())<a class="boton" href="{{ $jornadas->nextPageUrl() }}">Siguiente</a>@else<span></span>@endif
            </nav>
        @endif
    @endif

    @if($admin)
        <details class="bloque" style="margin-top:20px">
            <summary>Respaldo y limpieza</summary>
            <p class="suave" style="margin-bottom:12px">Descarga el respaldo antes de eliminar. Trabajadores, empresas y turnos se conservan.</p>
            <div class="fila">
                <a class="boton" href="{{ route('historial.backup') }}">Descargar respaldo completo</a>
                <button type="button" class="peligro" id="abrir-eliminar">Eliminar todo</button>
            </div>
        </details>

        <dialog id="dialogo-corregir">
            <h2>Corregir jornada</h2>
            <p class="suave" id="corregir-quien" style="margin-bottom:14px"></p>
            <form id="form-corregir" class="campos">
                <input type="hidden" name="id">
                <label>Ingreso <input type="datetime-local" name="ingreso" required></label>
                <label>Salida <input type="datetime-local" name="salida"></label>
                <label id="campo-extra">Extra <input type="datetime-local" name="extra"></label>
                <label>Motivo <input name="motivo" maxlength="500" required autocomplete="off"></label>
                <label>Tu contraseña <input type="password" name="password" required autocomplete="current-password"></label>
                <label class="casilla"><input type="checkbox" name="anular" value="1"> Anular esta jornada completa</label>
                <p class="error" role="alert"></p>
                <div class="fila"><button type="submit" class="principal">Guardar corrección</button><button type="button" data-cerrar>Cancelar</button></div>
            </form>
        </dialog>

        <dialog id="dialogo-eliminar">
            <h2>Eliminar todos los registros</h2>
            <form id="form-eliminar" class="campos">
                <p>Se borrarán todas las jornadas, marcas y correcciones. No se puede deshacer.</p>
                <label>Escribe ELIMINAR para confirmar <input name="clave" required autocomplete="off"></label>
                <p class="error" role="alert"></p>
                <div class="fila"><button type="submit" class="peligro">Eliminar definitivamente</button><button type="button" data-cerrar>Cancelar</button></div>
            </form>
        </dialog>
    @endif
@endsection

@if($admin)
    @push('scripts')
        <script src="{{ asset('js/historial.js') }}?v={{ filemtime(public_path('js/historial.js')) }}"></script>
    @endpush
@endif
