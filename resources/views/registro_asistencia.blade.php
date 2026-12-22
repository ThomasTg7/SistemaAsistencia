@extends('layouts.app')
@section('titulo', 'Marcar asistencia')

@section('contenido')
    <div class="marcaje">
        <section class="visor" data-tipo="ingreso">
            <video id="camara" autoplay playsinline muted></video>
            <p id="camara-mensaje" class="camara-mensaje">Abriendo cámara…</p>
            <p class="modo">Marcando: <strong id="modo">Ingreso</strong></p>
            <div id="resultado" class="resultado" role="alert" hidden>
                <p id="resultado-titulo" class="resultado-titulo"></p>
                <p id="resultado-persona" class="resultado-persona"></p>
                <p id="resultado-mensaje"></p>
                <div class="fila" id="resultado-acciones" hidden>
                    <button type="button" id="resultado-cerrar">Entendido</button>
                    <a class="boton" id="resultado-sesion" href="{{ route('login') }}">Iniciar sesión</a>
                </div>
            </div>
        </section>

        <section class="controles">
            <div class="tipos" role="group" aria-label="Qué se está marcando">
                <button type="button" data-tipo="ingreso" aria-pressed="true">Ingreso</button>
                <button type="button" data-tipo="salida" aria-pressed="false">Salida</button>
                <button type="button" data-tipo="horas_extras" aria-pressed="false">Extra</button>
            </div>

            <form id="form-rut" class="bloque campos">
                <label>Marcar con RUT
                    <input name="rut" required maxlength="20" autocomplete="off" autocapitalize="characters" placeholder="12345678-5">
                </label>
                <button type="submit" class="principal">Registrar</button>
            </form>

            <details class="bloque" id="faltantes">
                <summary>Ver quién falta</summary>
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
                    <button type="submit">Buscar</button>
                </form>
                <p id="faltantes-resumen" class="faltantes-resumen" role="status"></p>
                <ul id="faltantes-lista" class="lista"></ul>
            </details>

            @if(auth()->user()->isAdmin())
                <button type="button" id="abrir-manual">Registro manual</button>
            @endif
        </section>
    </div>

    @if(auth()->user()->isAdmin())
        <dialog id="dialogo-manual">
            <h2>Registro manual</h2>
            <form id="form-manual" class="campos">
                <label>RUT <input name="rut" required maxlength="20" autocomplete="off" placeholder="12345678-5"></label>
                <label>Marca
                    <select name="tipo"><option value="ingreso">Ingreso</option><option value="salida">Salida</option><option value="horas_extras">Extra</option></select>
                </label>
                <div class="campos dos">
                    <label>Fecha <input type="date" name="fecha" required></label>
                    <label>Hora <input type="time" name="hora" required></label>
                </div>
                <div id="manual-forzar" class="campos vista-previa" hidden>
                    <p>La hora está fuera del turno. Para guardarla igual, completa estos datos.</p>
                    <label>Día en que comenzó el turno <input type="date" name="fecha_jornada"></label>
                    <label>Motivo <input name="motivo" maxlength="500"></label>
                </div>
                <p class="error" role="alert"></p>
                <div class="fila"><button type="submit" class="principal">Guardar marca</button><button type="button" data-cerrar>Cancelar</button></div>
            </form>
        </dialog>
    @endif
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.min.js"></script>
    <script src="{{ asset('js/asistencia.js') }}?v={{ filemtime(public_path('js/asistencia.js')) }}"></script>
    <script src="{{ asset('js/modal_faltantes.js') }}?v={{ filemtime(public_path('js/modal_faltantes.js')) }}"></script>
    @if(auth()->user()->isAdmin())
        <script src="{{ asset('js/registro_extraordinario.js') }}?v={{ filemtime(public_path('js/registro_extraordinario.js')) }}"></script>
    @endif
@endpush
