@extends('layouts.app')
@section('titulo', 'Personas')

@php
    $usuario = auth()->user();
    $puedeCrear = $usuario->can('personas.crear');
    $puedeEditar = $usuario->can('personas.editar');
    $puedeImportar = $usuario->can('personas.importar');
    $accionesLote = \App\Personas\LotePersonas::accionesPermitidas();
    $bancos = ['Banco de Chile', 'Banco Estado', 'Banco Santander', 'Scotiabank', 'Banco BCI', 'Itaú Corpbanca', 'Banco Bice', 'Banco Security', 'Banco Falabella', 'Banco Ripley', 'Consorcio', 'MACH', 'Mercado Pago', 'Tenpo'];
    $estadosJornada = ['' => 'Toda la jornada', 'adentro' => 'Adentro', 'falta' => 'Faltan', 'salio' => 'Salieron'];
    $estadosPersona = ['activos' => 'Activos', 'inactivos' => 'Inactivos', 'todos' => 'Todos'];
    $empresaElegida = $empresas->firstWhere('id', $filtros['empresa_id']);
    $turnoElegido = $turnos->firstWhere('id', $filtros['turno_id']);
    $conFiltros = fn (array $cambios) => array_filter(array_replace($filtros, $cambios), fn ($valor) => $valor !== null && $valor !== '');
    $secundarios = array_filter([
        'activo' => $filtros['activo'] !== 'activos' ? 'Actividad · '.$estadosPersona[$filtros['activo']] : null,
        'empresa_id' => $filtros['empresa_id'] !== null ? 'Empresa · '.($empresaElegida?->nombre ?? $filtros['empresa_id']) : null,
        'turno_id' => $filtros['turno_id'] !== null ? 'Turno · '.($turnoElegido?->nombre ?? $filtros['turno_id']) : null,
        'fecha' => $filtros['fecha'] ? 'Jornada del '.\Carbon\CarbonImmutable::parse($filtros['fecha'])->format('d/m/Y') : null,
    ]);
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
        <form class="buscar" id="buscar-personas" method="GET" action="{{ route('trabajadores.index') }}">
            @foreach($conFiltros(['buscar_rut' => null]) as $campo => $valor)
                <input type="hidden" name="{{ $campo }}" value="{{ $valor }}">
            @endforeach
            <input type="search" id="buscar-persona" name="buscar_rut" maxlength="255" placeholder="Nombre o RUT" aria-label="Buscar por nombre o RUT" value="{{ $filtros['buscar_rut'] }}" autocomplete="off" enterkeyhint="search">
            <button type="submit" class="b claro">Buscar</button>
        </form>
        @can('asistencia.faltantes')
            <nav class="estados" id="filtros-persona" aria-label="Estado de la jornada">
                @foreach($estadosJornada as $valor => $texto)
                    <a href="{{ route('trabajadores.index', $conFiltros(['estado' => $valor, 'fecha' => $filtros['estado'] === $valor ? $filtros['fecha'] : null])) }}" @if($filtros['estado'] === $valor) aria-current="true" @endif>{{ $texto }}</a>
                @endforeach
            </nav>
        @endcan
        <div class="personas-filtros">
            <details class="personas-filtros-detalle">
                <summary class="b claro control-filtros">
                    Más filtros
                    @if($secundarios)<span class="filtros-cuenta">{{ count($secundarios) }}<span class="solo-lector"> activos</span></span>@endif
                    <x-icono nombre="despues"/>
                </summary>
                <form class="campos" id="filtros-secundarios-personas" method="GET" action="{{ route('trabajadores.index') }}">
                    @foreach(array_intersect_key($conFiltros([]), array_flip(['buscar_rut', 'estado', 'fecha'])) as $campo => $valor)
                        <input type="hidden" name="{{ $campo }}" value="{{ $valor }}">
                    @endforeach
                    <label>Actividad
                        <select id="activo-persona" name="activo">
                            @foreach($estadosPersona as $valor => $texto)
                                <option value="{{ $valor }}" @selected($filtros['activo'] === $valor)>{{ $texto }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Empresa
                        <select id="empresa-persona" name="empresa_id">
                            <option value="">Todas las empresas</option>
                            @if($filtros['empresa_id'] !== null && !$empresaElegida)
                                <option value="{{ $filtros['empresa_id'] }}" selected>Empresa {{ $filtros['empresa_id'] }}</option>
                            @endif
                            @foreach($empresas as $empresa)
                                <option value="{{ $empresa->id }}" @selected($filtros['empresa_id'] == $empresa->id)>{{ $empresa->nombre }}{{ $empresa->is_active ? '' : ' (desactivada)' }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Turno
                        <select id="turno-persona" name="turno_id">
                            <option value="">Todos los turnos</option>
                            @if($filtros['turno_id'] !== null && !$turnoElegido)
                                <option value="{{ $filtros['turno_id'] }}" data-empresa="{{ $filtros['empresa_id'] }}" selected>Turno {{ $filtros['turno_id'] }}</option>
                            @endif
                            @foreach($turnos as $turno)
                                <option value="{{ $turno->id }}" data-empresa="{{ $turno->empresa_id }}" @selected($filtros['turno_id'] === $turno->id)>{{ $turno->nombre }} · {{ $empresas->firstWhere('id', $turno->empresa_id)?->nombre }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="b">Aplicar filtros</button>
                </form>
            </details>
            @if($secundarios || $filtros['buscar_rut'] !== '' || $filtros['estado'] !== '')
                <a class="enlace filtros-restablecer" href="{{ route('trabajadores.index') }}">Limpiar filtros</a>
            @endif
            @if($secundarios)
                <ul class="filtros-aplicados" aria-label="Filtros adicionales activos">
                    @foreach($secundarios as $campo => $etiqueta)
                        @php($quitar = $campo === 'turno_id' ? ['turno_id' => null, 'fecha' => null] : [$campo => null])
                        <li><a class="filtro-aplicado" href="{{ route('trabajadores.index', $conFiltros($quitar)) }}" aria-label="Quitar filtro {{ $etiqueta }}"><span>{{ $etiqueta }}</span><span aria-hidden="true">×</span></a></li>
                    @endforeach
                </ul>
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
        <p class="vacio" id="sin-personas" @if($trabajadores->isNotEmpty()) hidden @endif><x-icono nombre="personas"/>Nadie coincide con esta búsqueda.</p>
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
                <label>RUT <input name="rut" data-formato-rut maxlength="20" required autocomplete="off" placeholder="12.345.678-5"><small>Incluye el dígito verificador. Los puntos y el guion son opcionales.</small></label>
                <label>Fecha de ingreso <input type="date" name="fecha_ingreso" required min="{{ $ingresoDesde }}" max="{{ $ingresoHasta }}"></label>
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
    <dialog id="dialogo-importar" aria-labelledby="titulo-importar">
        <h2 id="titulo-importar">Cargar personas con Excel</h2>
        <form id="form-importar" class="campos">
            <section>
                <h3>1. Descarga la plantilla</h3>
                <p>La empresa y el turno deben estar activos. Al crear una empresa se generan los turnos Día y Noche. Si los cambias, vuelve a descargar la plantilla.</p>
                @can('turnos.ver')
                    <a class="enlace" href="{{ route('configuracion.turnos.index') }}">Revisar empresas y turnos</a>
                @endcan
                <a class="b claro" href="{{ route('trabajadores.plantilla') }}">Descargar plantilla</a>
            </section>
            <aside class="guia-excel" aria-labelledby="titulo-guia-excel">
                <h3 id="titulo-guia-excel">Cómo llenar el Excel</h3>
                <p>En la hoja <strong>Personas</strong>, usa una fila por trabajador desde la fila 2. Conserva los encabezados.</p>
                <p>Los encabezados, la empresa, el turno y la salud se comparan sin distinguir tildes ni mayúsculas. Los nombres y apellidos se guardan como los escribas.</p>
                <h4><span class="muestra-excel">*</span> Obligatorios · verde oscuro</h4>
                <dl>
                    <dt>Empresa y turno</dt>
                    <dd>Elige primero la empresa y luego uno de sus turnos. Escribe el nombre del turno, por ejemplo «Día», sin las horas.</dd>
                    <dt>Nombres y apellidos</dt>
                    <dd>Usa dos columnas. Por ejemplo, «Ana María» en Nombres y «Soto Pérez» en Apellidos.</dd>
                    <dt>RUT</dt>
                    <dd>Incluye el dígito verificador. Se acepta 12.345.678-5, 12345678-5 o 123456785, y también K o k.</dd>
                    <dt>Fecha de ingreso</dt>
                    <dd>Indica cuándo empieza a trabajar, por ejemplo 15/12/2026.</dd>
                </dl>
                <h4><span class="muestra-excel opcional"></span> Opcionales · verde claro</h4>
                <p>Teléfono, domicilio, banco, tipo de cuenta, número de cuenta, AFP y salud (FONASA o ISAPRE). Puedes dejarlos en blanco.</p>
                @cannot('personas.datos_privados')
                    <p class="alerta">Tu cuenta no puede importar datos privados. Deja vacías las columnas opcionales.</p>
                @endcannot
            </aside>
            <section>
                <h3>2. Sube el archivo</h3>
                <p>También puedes usar tu propio Excel con los mismos títulos. Hasta 1.000 personas y 5 MB por archivo (.xlsx o .xls).</p>
                <input type="file" name="archivo" accept=".xlsx,.xls" required aria-label="Excel con personas">
            </section>
            <section>
                <h3>3. Revisa y confirma</h3>
                <p>Pulsa los avisos para corregir datos, asigna las columnas desconocidas o edita varias filas en grupo. Puedes descargar una copia antes de confirmar. Las fichas activas no se modifican y los reingresos se confirman por separado.</p>
            </section>
            <p class="error" role="alert"></p>
            <div class="guardar"><button type="button" class="b claro" data-cerrar>Cancelar</button></div>
        </form>
        <div id="revision" hidden data-reactivar="{{ $usuario->can('personas.estado') ? 1 : 0 }}">
            <div class="xl-barra">
                <strong id="xl-archivo"></strong>
                <button type="button" class="enlace" id="xl-salir">Cambiar archivo</button>
            </div>
            <nav id="xl-filtros" aria-label="Filtrar filas"></nav>
            <div id="xl-columnas"></div>
            <div class="xl-barra">
                <input type="search" id="xl-buscar" placeholder="Buscar nombre, RUT o fila" aria-label="Buscar en la planilla">
                <button class="b claro" id="xl-lote">Corregir en grupo</button>
                <button class="enlace" id="xl-deshacer">Deshacer</button>
                <button class="enlace" id="xl-descargar">Descargar Excel</button>
            </div>
            <p id="xl-info" role="status"></p>
            <p class="error" role="alert"></p>
            <div id="xl-tabla"></div>
            <div id="xl-paginas" class="xl-barra"></div>
            <div class="guardar">
                <div class="botones" id="xl-acciones"></div>
                <button class="b claro" id="xl-cerrar">Cerrar</button>
            </div>
        </div>
    </dialog>
    <dialog id="xl-detalle" aria-labelledby="xl-titulo">
        <h2 id="xl-titulo"></h2>
        <div id="xl-contenido" class="campos"></div>
        <div id="xl-pie" class="guardar"></div>
    </dialog>
@endif
@endsection

@push('scripts')
    <x-script nombre="personas"/>
    @if($puedeImportar)<x-script nombre="personas_excel"/>@endif
    @if($puedeCrear || $puedeEditar || $puedeImportar || $usuario->can('personas.estado') || $usuario->can('personas.turnos'))<x-script nombre="personas_admin"/>@endif
    @if($accionesLote && $trabajadores->isNotEmpty())<x-script nombre="personas_lotes"/>@endif
@endpush

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/personas.css') }}">
    @if($puedeImportar)<link rel="stylesheet" href="{{ asset('css/personas_excel.css') }}?v={{ filemtime(base_path('public/css/personas_excel.css')) }}">@endif
    <link rel="stylesheet" href="{{ asset('css/filtros.css') }}">
@endpush
