@extends('layouts.app')
@section('titulo', 'Personas')

@php
    $usuario = auth()->user();
    $puedeCrear = $usuario->can('personas.crear');
    $puedeEditar = $usuario->can('personas.editar');
    $puedeImportar = $usuario->can('personas.importar');
    $accionesLote = \App\Personas\LotePersonas::accionesPermitidas();
    $bancos = ['Banco de Chile', 'Banco Estado', 'Banco Santander', 'Scotiabank', 'Banco BCI', 'Itaú Corpbanca', 'Banco Bice', 'Banco Security', 'Banco Falabella', 'Banco Ripley', 'Consorcio', 'MACH', 'Mercado Pago', 'Tenpo'];
@endphp

@section('contenido')
<div class="personas">
    <div class="lista">
        <div class="tope">
            <h1>Personas</h1>
            @if($puedeCrear || $puedeImportar)
                <div class="botones">
                    @if($puedeImportar)<button type="button" class="b claro" data-abrir="dialogo-importar" aria-label="Cargar Excel"><span class="solo-pc">Cargar</span>Excel</button>@endif
                    @if($puedeCrear)<button type="button" class="b" id="agregar-persona">Agregar</button>@endif
                </div>
            @endif
        </div>
        <form class="buscar" id="buscar-personas">
            <input type="search" id="buscar-persona" name="buscar_rut" placeholder="Nombre o RUT" aria-label="Buscar por nombre o RUT" value="{{ $filtros['buscar_rut'] }}" autocomplete="off">
            <button type="submit" class="b claro">Buscar</button>
        </form>
        @can('asistencia.faltantes')
        <div class="estados" id="filtros-persona">
            @foreach(['' => 'Toda la jornada', 'adentro' => 'Adentro', 'falta' => 'Faltan', 'salio' => 'Salieron'] as $valor => $texto)
                <button type="button" data-estado="{{ $valor }}" aria-pressed="{{ $filtros['estado'] === $valor ? 'true' : 'false' }}">{{ $texto }}</button>
            @endforeach
        </div>
        @endcan
        <div class="por-empresa">
            <select id="activo-persona" aria-label="Estado del trabajador">
                @foreach(['activos' => 'Activos', 'inactivos' => 'Inactivos', 'todos' => 'Todos'] as $valor => $texto)
                    <option value="{{ $valor }}" @selected($filtros['activo'] === $valor)>{{ $texto }}</option>
                @endforeach
            </select>
            <select id="empresa-persona" aria-label="Empresa">
                <option value="">Todas las empresas</option>
                @foreach($empresas as $empresa)<option value="{{ $empresa->id }}" @selected($filtros['empresa_id'] == $empresa->id)>{{ $empresa->nombre }}{{ $empresa->is_active ? '' : ' (desactivada)' }}</option>@endforeach
            </select>
            <select id="turno-persona" aria-label="Turno">
                <option value="">Todos los turnos</option>
                @foreach($turnos as $turno)
                    @if($filtros['empresa_id'] === null || $filtros['empresa_id'] == $turno->empresa_id)
                        <option value="{{ $turno->id }}" @selected($filtros['turno_id'] === $turno->id)>{{ $turno->nombre }}{{ $filtros['empresa_id'] === null ? ' · '.$empresas->firstWhere('id', $turno->empresa_id)?->nombre : '' }}</option>
                    @endif
                @endforeach
            </select>
            @if($filtros['fecha'])
                <p class="suave">Jornada del {{ \Carbon\CarbonImmutable::parse($filtros['fecha'])->format('d/m/Y') }}</p>
            @endif
        </div>
        @if($accionesLote && $trabajadores->isNotEmpty())
            <div class="lote-controles" id="lote-controles">
                <button type="button" class="b claro" id="lote-seleccionar" aria-pressed="false">Seleccionar personas</button>
                <label hidden><input type="checkbox" id="lote-marcar-pagina"> Marcar esta página</label>
                <button type="button" class="b claro" id="lote-acciones" data-abrir="dialogo-lote-personas" hidden>Acciones de selección</button>
                <span id="lote-conteo" class="suave" aria-live="polite"></span>
            </div>
        @endif
        <ul class="gente" id="gente">
            @foreach($trabajadores as $persona)
                @php([$estado, $texto] = $estados[$persona->id] ?? ['', ''])
                <li>
                @if($accionesLote)<label class="lote-casilla" hidden><input type="checkbox" name="lote_persona" value="{{ $persona->id }}" aria-label="Seleccionar {{ $persona->nombre_completo }}"> Seleccionar</label>@endif
                <a href="#persona-{{ $persona->id }}" data-rut="{{ $persona->rut }}" data-nombre="{{ $persona->nombre_completo }}" data-estado="{{ $estado }}" data-empresa="{{ $persona->empresa_id }}">
                    <b>{{ $persona->nombre_completo }}</b>
                    <span class="suave">{{ $persona->turnoHabitual?->nombre ?? 'Sin turno' }}{{ $persona->activo ? '' : ' · Inactivo' }}</span>
                    @if($texto)<span class="estado {{ $estado }} {{ $texto === 'Por llegar' ? 'aun' : '' }}">{{ $texto }}</span>@endif
                </a></li>
            @endforeach
        </ul>
        @if($trabajadores->hasPages())
            <nav class="paginas" aria-label="Páginas de personas">
                @if($trabajadores->previousPageUrl())<a class="b claro" href="{{ $trabajadores->previousPageUrl() }}">Anterior</a>@else<span></span>@endif
                <span>Página {{ $trabajadores->currentPage() }} de {{ $trabajadores->lastPage() }}</span>
                @if($trabajadores->nextPageUrl())<a class="b claro" href="{{ $trabajadores->nextPageUrl() }}">Siguiente</a>@else<span></span>@endif
            </nav>
        @endif
        <p class="vacio" id="sin-personas" @if($trabajadores->isNotEmpty()) hidden @endif>Nadie coincide con esta búsqueda.</p>
    </div>
    <section class="ficha-panel" id="ficha" aria-live="polite"></section>
</div>

@if($accionesLote && $trabajadores->isNotEmpty())
    @include('personas.lotes')
@endif

@if($puedeCrear || $puedeEditar)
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
            <label data-dato-asignacion>Empresa
                <select name="empresa_id" required>
                    <option value="">Elige una empresa</option>
                    @foreach($empresas as $empresa)<option value="{{ $empresa->id }}" @if(! $empresa->is_active) data-desactivada @endif>{{ $empresa->nombre }}{{ $empresa->is_active ? '' : ' (desactivada)' }}</option>@endforeach
                </select>
            </label>
            <label data-dato-asignacion>Turno
                <select name="turno_id" required>
                    <option value="">Elige un turno</option>
                    @foreach($turnos as $turno)<option value="{{ $turno->id }}" data-empresa="{{ $turno->empresa_id }}">{{ $turno->nombre }}</option>@endforeach
                </select>
            </label>
            @can('personas.datos_privados')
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
            @endcan
            <p class="error" role="alert"></p>
            <div class="guardar"><button type="submit" class="b">Guardar</button><button type="button" class="b claro" data-cerrar>Cancelar</button></div>
        </form>
    </dialog>
@endif

@if($puedeImportar)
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
            @can('personas.estado')
                <button class="b claro" id="reactivar-excel" type="submit" hidden>Confirmar solo reingresos</button>
            @endcan
        </form>
    </dialog>
@endif
@endsection

@push('scripts')
    <x-script nombre="personas"/>
    @if($puedeCrear || $puedeEditar || $puedeImportar || $usuario->can('personas.estado') || $usuario->can('personas.turnos'))<x-script nombre="personas_admin"/>@endif
    @if($accionesLote && $trabajadores->isNotEmpty())<x-script nombre="personas_lotes"/>@endif
@endpush

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/personas.css') }}">
@endpush
