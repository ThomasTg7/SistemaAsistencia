@extends('layouts.app')
@section('titulo', 'Marcar asistencia')
@section('clase', 'pagina-marcar')

@php($admin = auth()->user()->can('asistencia.extraordinaria'))

@section('contenido')
<div class="marcar">
    <section class="camara" data-tipo="ingreso">
        <video id="camara" autoplay playsinline muted></video>
        <h1 class="que grande"><span class="solo-lector">Marcando: </span><span id="modo">Ingreso</span></h1>
        <div class="marco" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
        <p id="camara-mensaje" class="guia">Abriendo cámara…</p>
    </section>

    <div id="resultado" class="resultado" role="alert" tabindex="-1" hidden>
        <p id="resultado-titulo" class="grande"></p>
        <p id="resultado-persona" class="persona"></p>
        <p id="resultado-mensaje"></p>
        <div class="botones" id="resultado-acciones" hidden>
            <button type="button" class="b claro" id="verificar-marca" hidden>Comprobar</button>
            <button type="button" class="b claro" id="resultado-cerrar">Entendido</button>
            <button type="button" class="b claro" id="confirmar-salida" hidden>Sí, registrar salida</button>
            <a class="b claro" id="resultado-sesion" href="{{ route('login') }}">Iniciar sesión</a>
        </div>
    </div>

    <section class="mandos">
        <p class="sin-red" role="status" id="sin-red" hidden>Sin conexión. Espera a que vuelva la red antes de marcar.</p>
        <div class="ultima-movil" role="status" id="ultima-movil" @if(!$ultimaPropia) hidden @endif>
            <span>Última confirmación</span>
            <strong id="ultima-nombre">{{ $ultimaPropia?->jornada->trabajador->nombre_completo }}</strong>
            <span id="ultima-hora">@if($ultimaPropia){{ $ultimaPropia->tipo->etiqueta() }} {{ $ultimaPropia->marcada_at->format($ultimaPropia->marcada_at->isToday() ? 'H:i' : 'd/m H:i') }}@endif</span>
        </div>
        <div class="tipos" role="group" aria-label="Qué se está marcando">
            <button type="button" data-tipo="ingreso" aria-pressed="true">Ingreso</button>
            <button type="button" data-tipo="salida" aria-pressed="false">Salida</button>
            <button type="button" data-tipo="horas_extras" aria-pressed="false">Extra</button>
        </div>

        <div class="modos-marca">
            <div class="alternar-lector">
                <button type="button" class="b claro abrir-rut" aria-controls="form-rut" aria-expanded="false">Marcar con RUT</button>
                <button type="button" class="b claro" id="reintentar-camara" hidden>Reintentar cámara</button>
            </div>
            <div class="otros">
                @can('asistencia.faltantes')<button type="button" class="enlace" data-abrir="dialogo-faltantes">Ver quién falta</button>@endcan
                @if($admin)<button type="button" class="enlace" id="abrir-manual">Registro manual</button>@endif
            </div>
        </div>
        <form id="form-rut" class="con-rut" hidden>
            {{-- El teclado de la pantalla reemplaza al del teléfono; en PC también se puede escribir. --}}
            <input class="num" name="rut" required maxlength="20" inputmode="none" autocomplete="off" placeholder="RUT" aria-label="RUT">
            <div class="teclado">
                @foreach([1, 2, 3, 4, 5, 6, 7, 8, 9, 'K', 0] as $tecla)<button type="button" class="num" data-tecla="{{ $tecla }}">{{ $tecla }}</button>@endforeach
                <button type="button" class="borrar" data-tecla="borrar">Borrar</button>
            </div>
            <button type="submit" class="b" id="marcar-rut">Marcar ingreso</button>
        </form>

        <label class="casilla"><input type="checkbox" id="sonido">Sonido en este dispositivo</label>
        <div class="ultimas">
            <h3>{{ auth()->user()->can('historial.ver') ? 'Últimas marcas' : 'Confirmadas en esta pantalla' }}</h3>
            <ul id="ultimas" class="lista-simple">
                @foreach($ultimas as $marca)<li><span>{{ $marca->jornada->trabajador->nombre_completo }}</span><span class="suave">{{ $marca->tipo->etiqueta() }} {{ $marca->marcada_at->format('H:i') }}</span></li>@endforeach
            </ul>
        </div>
    </section>
</div>

@can('asistencia.faltantes')
<dialog id="dialogo-faltantes">
    <h2>Quién falta</h2>
    <form id="form-faltantes" class="campos">
        <label>Turno
            <select name="turno_id" required>
                @foreach($empresas as $empresa)
                    <optgroup label="{{ $empresa->nombre }}">
                        @foreach($empresa->turnos as $turno)<option value="{{ $turno->id }}">{{ $empresa->nombre }}: {{ $turno->nombre }}</option>@endforeach
                    </optgroup>
                @endforeach
            </select>
        </label>
        <label>Marca
            <select name="tipo"><option value="ingreso">Ingreso</option><option value="salida">Salida</option><option value="horas_extras">Extra</option></select>
        </label>
        <div class="guardar"><button type="submit" class="b">Ver lista</button><button type="button" class="b claro" data-cerrar>Cerrar</button></div>
    </form>
    <p id="faltantes-resumen" role="status" style="margin:18px 0 8px;font-weight:600"></p>
    <ul id="faltantes-lista" class="lista-simple"></ul>
</dialog>
@endcan

@if($admin)
    <dialog id="dialogo-manual">
        <h2>Registro manual</h2>
        <form id="form-manual" class="campos">
            <label>RUT <input name="rut" data-formato-rut required maxlength="20" autocomplete="off" placeholder="12.345.678-5"><small>Incluye el dígito verificador. Los puntos y el guion son opcionales.</small></label>
            <label>Marca
                <select name="tipo"><option value="ingreso">Ingreso</option><option value="salida">Salida</option><option value="horas_extras">Extra</option></select>
            </label>
            <div class="dos">
                <label>Fecha <input type="date" name="fecha" required></label>
                <label>Hora <input type="time" name="hora" required></label>
            </div>
            <div id="manual-forzar" class="campos" hidden>
                <p class="frase">La hora está fuera del turno. Para guardarla igual, completa estos datos.</p>
                <label>Día en que comenzó el turno <input type="date" name="fecha_jornada"></label>
                <label>Motivo <input name="motivo" maxlength="500"></label>
            </div>
            <p class="error" role="alert"></p>
            <div class="guardar"><button type="submit" class="b">Guardar marca</button><button type="button" class="b claro" data-cerrar>Cancelar</button></div>
        </form>
    </dialog>
@endif
@endsection

@push('scripts')
    <script src="{{ asset('js/vendor/jsQR-1.4.0.js') }}"></script>
    <x-script nombre="asistencia"/>
    @can('asistencia.faltantes')<x-script nombre="modal_faltantes"/>@endcan
    @if($admin)<x-script nombre="registro_extraordinario"/>@endif
@endpush
