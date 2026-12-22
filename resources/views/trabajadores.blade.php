@extends('layouts.app')
@section('titulo', 'Personas')

@php
    $admin = auth()->user()->isAdmin();
    $bancos = ['Banco de Chile', 'Banco Estado', 'Banco Santander', 'Scotiabank', 'Banco BCI', 'Itaú Corpbanca', 'Banco Bice', 'Banco Security', 'Banco Falabella', 'Banco Ripley', 'Consorcio', 'MACH', 'Mercado Pago', 'Tenpo'];
@endphp

@section('contenido')
<div class="personas">
    <div class="lista">
        <div class="tope">
            <h1>Personas</h1>
            @if($admin)
                <div class="botones">
                    <button type="button" class="b claro" data-abrir="dialogo-importar" aria-label="Cargar Excel"><span class="solo-pc">Cargar</span>Excel</button>
                    <button type="button" class="b" id="agregar-persona">Agregar</button>
                </div>
            @endif
        </div>
        <div class="buscar"><input type="search" id="buscar-persona" placeholder="Nombre o RUT" aria-label="Buscar por nombre o RUT" value="{{ $filtros['buscar_rut'] }}" autocomplete="off"></div>
        <div class="estados" id="filtros-persona">
            @foreach(['' => 'Todos', 'adentro' => 'Adentro', 'falta' => 'Faltan', 'salio' => 'Salieron'] as $valor => $texto)
                <button type="button" data-estado="{{ $valor }}" aria-pressed="{{ request('estado', '') === $valor ? 'true' : 'false' }}">{{ $texto }}</button>
            @endforeach
        </div>
        <div class="por-empresa">
            <select id="empresa-persona" aria-label="Empresa">
                <option value="">Todas las empresas</option>
                @foreach($empresas as $empresa)<option value="{{ $empresa->id }}" @selected($filtros['empresa_id'] == $empresa->id)>{{ $empresa->nombre }}{{ $empresa->is_active ? '' : ' (desactivada)' }}</option>@endforeach
            </select>
        </div>
        <ul class="gente" id="gente">
            @foreach($trabajadores as $persona)
                @php([$estado, $texto] = $estados[$persona->id] ?? ['', ''])
                <li><a href="#persona-{{ $persona->id }}" data-rut="{{ $persona->rut }}" data-nombre="{{ $persona->nombre_completo }}" data-estado="{{ $estado }}" data-empresa="{{ $persona->empresa_id }}">
                    <b>{{ $persona->nombre_completo }}</b>
                    <span class="suave">{{ $persona->turnoHabitual?->nombre ?? 'Sin turno' }}</span>
                    @if($texto)<span class="estado {{ $estado }} {{ $texto === 'Por llegar' ? 'aun' : '' }}">{{ $texto }}</span>@endif
                </a></li>
            @endforeach
        </ul>
        <p class="vacio" id="sin-personas" hidden>{{ $trabajadores->isEmpty() ? 'Aún no hay personas. Agrega la primera o carga un Excel.' : 'Nadie coincide con esta búsqueda.' }}</p>
    </div>
    <section class="ficha-panel" id="ficha" aria-live="polite"></section>
</div>

@if($admin)
    <dialog id="dialogo-persona">
        <h2 id="titulo-persona">Agregar persona</h2>
        <form id="form-persona" class="campos">
            <input type="hidden" name="id">
            <div class="dos">
                <label>Nombres <input name="nombres" maxlength="255" required autocomplete="off"></label>
                <label>Apellidos <input name="apellidos" maxlength="255" required autocomplete="off"></label>
            </div>
            <div class="dos">
                <label>RUT <input name="rut" maxlength="12" required autocomplete="off" placeholder="12345678-5"></label>
                <label>Fecha de ingreso <input type="date" name="fecha_ingreso" required></label>
            </div>
            <label>Empresa
                <select name="empresa_id" required>
                    <option value="">Elige una empresa</option>
                    @foreach($empresas as $empresa)<option value="{{ $empresa->id }}" @if(! $empresa->is_active) data-desactivada @endif>{{ $empresa->nombre }}{{ $empresa->is_active ? '' : ' (desactivada)' }}</option>@endforeach
                </select>
            </label>
            <label>Turno
                <select name="turno_id" required>
                    <option value="">Elige un turno</option>
                    @foreach($turnos as $turno)<option value="{{ $turno->id }}" data-empresa="{{ $turno->empresa_id }}">{{ $turno->nombre }}</option>@endforeach
                </select>
            </label>
            <details class="desplegable">
                <summary>Contacto, pago y previsión (opcional)</summary>
                <div class="campos">
                    <div class="dos">
                        <label>Teléfono <input name="numero_contacto" maxlength="20" inputmode="tel" placeholder="+56912345678" autocomplete="off"></label>
                        <label>Domicilio <input name="domicilio" maxlength="255" autocomplete="off"></label>
                    </div>
                    <div class="dos">
                        <label>Banco
                            <select name="banco"><option value="">Sin indicar</option>@foreach([...$bancos, 'Otro'] as $banco)<option>{{ $banco }}</option>@endforeach</select>
                        </label>
                        <label id="campo-otro-banco" hidden>¿Cuál banco? <input name="banco_otro" maxlength="100" autocomplete="off"></label>
                    </div>
                    <div class="dos">
                        <label>Tipo de cuenta
                            <select name="tipo_cuenta"><option value="">Sin indicar</option>@foreach(['Cuenta RUT', 'Cuenta Vista', 'Cuenta Corriente', 'Cuenta de Ahorro'] as $tipo)<option>{{ $tipo }}</option>@endforeach</select>
                        </label>
                        <label>Número de cuenta <input name="numero_cuenta" maxlength="50" inputmode="numeric" autocomplete="off"></label>
                    </div>
                    <div class="dos">
                        <label>AFP <input name="afp" maxlength="100" autocomplete="off"></label>
                        <label>Salud <select name="sistema_salud"><option value="">Sin indicar</option><option>FONASA</option><option>ISAPRE</option></select></label>
                    </div>
                </div>
            </details>
            <p class="error" role="alert"></p>
            <div class="guardar"><button type="submit" class="b">Guardar</button><button type="button" class="b claro" data-cerrar>Cancelar</button></div>
            <button type="button" class="enlace rojo" id="abrir-eliminar-persona">Eliminar persona</button>
        </form>
    </dialog>

    <dialog id="dialogo-eliminar-persona">
        <h2>Eliminar persona</h2>
        <form id="form-eliminar-persona" class="campos">
            <input type="hidden" name="id">
            <p>Se borrará a <strong id="eliminar-quien"></strong> con toda su asistencia. No se puede deshacer.</p>
            <label>Escribe ELIMINAR para confirmar <input name="clave" required autocomplete="off"></label>
            <p class="error" role="alert"></p>
            <div class="guardar"><button type="submit" class="b peligro">Eliminar definitivamente</button><button type="button" class="b claro" data-cerrar>Cancelar</button></div>
        </form>
    </dialog>

    <dialog id="dialogo-importar">
        <h2>Cargar personas con Excel</h2>
        <form id="form-importar" class="campos">
            <ol class="pasos">
                <li><h3>1. Descarga la plantilla</h3><p class="suave">Trae listas con tus empresas y turnos para elegir.</p><a class="b claro" href="{{ route('trabajadores.plantilla') }}">Descargar plantilla</a></li>
                <li><h3>2. Llénala y súbela</h3><p class="suave">También sirve tu propio Excel si tiene esos títulos.</p>
                    <input type="file" name="archivo" accept=".xlsx,.xls" required aria-label="Excel con personas"></li>
            </ol>
            <div id="revision" class="revision" role="status"></div>
            <p class="error" role="alert"></p>
            <div class="guardar"><button type="submit" class="b" disabled>Agregar personas</button><button type="button" class="b claro" data-cerrar>Cancelar</button></div>
        </form>
    </dialog>
@endif
@endsection

@push('scripts')
    <x-script nombre="personas"/>
    @if($admin)<x-script nombre="personas_admin"/>@endif
@endpush
