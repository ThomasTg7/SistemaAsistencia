<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Perfiles y QR Trabajadores</title>
    <link rel="stylesheet" href="{{ asset('css/styles2.css') }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" type="image/x-icon">
    <meta name="csrf-token" content="{{ csrf_token() }}">
</head>
<body>


<header>
    <h1 class="page-title">Perfiles y QR Trabajadores</h1>
</header>


<main>
    <section class="search-section">
        <a href="{{ route('inicio') }}" class="back-button">
            ← Volver
            <svg xmlns="http://www.w3.org/2000/svg" class="icon-house" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/>
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 22V12h6v10"/>
            </svg>
        </a>
        
        <div class="search-group">
            <select id="empresa-filter" class="filter-select">
                <option value="">-- Todas las Empresas --</option>
                {{-- ✅ CORRECTO: El filtro usa $empresas (activas + inactivas con trabajadores) --}}
                @foreach($empresas as $empresa)
                    <option value="{{ $empresa->id }}" {{ (isset($filtros['empresa_id']) && $filtros['empresa_id'] == $empresa->id) ? 'selected' : '' }}>
                        {{ $empresa->nombre }} {{ $empresa->is_active ? '' : '(Inactiva)' }}
                    </option>
                @endforeach
            </select>
            <input type="text" id="rut-search" class="search-bar" 
                   placeholder="Buscar trabajador por RUT..." value="{{ $filtros['buscar_rut'] ?? '' }}">
        </div>
        
        {{-- ✅ BOTÓN CREAR SOLO VISIBLE PARA ADMIN --}}
        @if(auth()->user()->isAdmin())
            <button class="create-profile-button">Crear Perfil y QR</button>
        @endif
    </section>


    <section id="lista-trabajadores" class="profiles-section">
        @if($trabajadores->isEmpty())
            <p>No se encontraron trabajadores con los filtros especificados.</p>
        @endif


        @foreach($trabajadores as $trabajador)
            <div class="profile-card" data-empresa-id="{{ $trabajador->empresa_id }}" data-rut="{{ $trabajador->rut }}">
                <h2>{{ $trabajador->nombres }} {{ $trabajador->apellidos }}</h2>
                <p><strong>Empresa:</strong> {{ $trabajador->empresa->nombre ?? 'No asignada' }}</p>
                <p><strong>RUT:</strong> {{ $trabajador->rut }}</p>
                <p><strong>Turno:</strong> {{ $trabajador->turnoHabitual?->nombre ?? 'Sin asignar' }}</p>


                <div class="botones-contenedor">
                    @if($trabajador->qr_code && file_exists(public_path($trabajador->qr_code)))
                        <button class="boton-tarjeta btn-descargar-qr" 
                                data-ruta="{{ asset($trabajador->qr_code) }}" 
                                data-nombre="{{ urlencode($trabajador->rut . '_' . $trabajador->apellidos . '_' . $trabajador->nombres) }}.png">
                            Descargar QR
                        </button>
                    @else
                        <p class="qr-not-available">QR no disponible</p>
                    @endif


                    {{-- ✅ BOTÓN VER/EDITAR VISIBLE PARA TODOS --}}
                    <button class="boton-tarjeta btn-ver-editar" data-id="{{ $trabajador->id }}">Ver/Editar</button>
                </div>
            </div>
        @endforeach
    </section>


    <div id="modal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>{{ auth()->user()->isAdmin() ? 'Editar/Ver Perfil' : 'Ver Perfil' }}</h2>
                <span class="close">&times;</span>
            </div>
            <form id="editForm" method="POST" action="{{ route('trabajadores.update') }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="id" id="trabajadorId">
                
                <div class="modal-body">
                    <div class="form-columns">
                        {{-- Columna Izquierda --}}
                        <div class="form-column">
                            <div class="form-group">
                                <label for="trabajadorEmpresa">Empresa:</label>
                                <select name="empresa_id" id="trabajadorEmpresa" required {{ auth()->user()->isAdmin() ? '' : 'disabled' }}>
                                    <option value="">-- Seleccione una empresa --</option>
                                    {{-- ✅ CAMBIO AQUÍ: Usamos $empresas_todas --}}
                                    @foreach($empresas_todas as $empresa)
                                        {{-- Mostramos si está inactiva para dar contexto al admin --}}
                                        <option value="{{ $empresa->id }}">{{ $empresa->nombre }} {{ $empresa->is_active ? '' : '(Inactiva)' }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="trabajadorNombres">Nombres:</label>
                                <input type="text" name="nombres" id="trabajadorNombres" required {{ auth()->user()->isAdmin() ? '' : 'readonly' }}>
                            </div>
                            <div class="form-group">
                                <label for="trabajadorApellidos">Apellidos:</label>
                                <input type="text" name="apellidos" id="trabajadorApellidos" required {{ auth()->user()->isAdmin() ? '' : 'readonly' }}>
                            </div>
                            <div class="form-group">
                                <label for="trabajadorRut">RUT:</label>
                                <input type="text" name="rut" id="trabajadorRut" placeholder="RUT sin puntos y con guión" readonly>
                            </div>
                            <div class="form-group">
                                <label for="trabajadorFechaIngreso">Fecha de Ingreso:</label>
                                <input type="date" name="fecha_ingreso" id="trabajadorFechaIngreso" required {{ auth()->user()->isAdmin() ? '' : 'readonly' }}>
                            </div>
                            <div class="form-group">
                                <label for="trabajadorTurno">Turno:</label>
                                <select name="turno_id" id="trabajadorTurno" data-empresa="trabajadorEmpresa" required {{ auth()->user()->isAdmin() ? '' : 'disabled' }}>
                                    <option value="">-- Seleccione un turno --</option>
                                    @foreach($turnos as $turno)
                                        <option value="{{ $turno->id }}" data-empresa-id="{{ $turno->empresa_id }}">{{ $turno->nombre }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        
                        {{-- Columna Derecha --}}
                        <div class="form-column">
                             <div class="form-group">
                                <label for="trabajadorNumeroContacto">Número Contacto:</label>
                                <input type="text" name="numero_contacto" id="trabajadorNumeroContacto" placeholder="Ej: +56912345678" {{ auth()->user()->isAdmin() ? '' : 'readonly' }}>
                            </div>
                            <div class="form-group">
                                <label for="trabajadorDomicilio">Domicilio:</label>
                                <input type="text" name="domicilio" id="trabajadorDomicilio" placeholder="Ej: Av. Siempre Viva 123" {{ auth()->user()->isAdmin() ? '' : 'readonly' }}>
                            </div>
                            <div class="form-group">
                                <label for="trabajadorBanco">Banco:</label>
                                <select name="banco" id="trabajadorBanco" class="banco-select" {{ auth()->user()->isAdmin() ? '' : 'disabled' }}>
                                    <option value="">-- No especificado --</option>
                                    <option value="Banco de Chile">Banco de Chile</option>
                                    <option value="Banco Estado">Banco Estado</option>
                                    <option value="Banco Santander">Banco Santander</option>
                                    <option value="Scotiabank">Scotiabank</option>
                                    <option value="Banco BCI">Banco BCI</option>
                                    <option value="Itaú Corpbanca">Itaú Corpbanca</option>
                                    <option value="Banco Bice">Banco Bice</option>
                                    <option value="Banco Security">Banco Security</option>
                                    <option value="Banco Falabella">Banco Falabella</option>
                                    <option value="Banco Ripley">Banco Ripley</option>
                                    <option value="Consorcio">Consorcio</option>
                                    <option value="MACH">MACH</option>
                                    <option value="Mercado Pago">Mercado Pago</option>
                                    <option value="Tenpo">Tenpo</option>
                                    <option value="Otro">Otro</option>
                                </select>
                                <input type="text" name="banco_otro" id="trabajadorBancoOtro" class="banco-otro-input" placeholder="Especifique el banco" {{ auth()->user()->isAdmin() ? '' : 'readonly' }}>
                            </div>
                            <div class="form-group">
                                <label for="trabajadorTipoCuenta">Tipo de Cuenta:</label>
                                <select name="tipo_cuenta" id="trabajadorTipoCuenta" {{ auth()->user()->isAdmin() ? '' : 'disabled' }}>
                                    <option value="">-- No especificado --</option>
                                    <option value="Cuenta Corriente">Cuenta Corriente</option>
                                    <option value="Cuenta Vista">Cuenta Vista</option>
                                    <option value="Cuenta de Ahorro">Cuenta de Ahorro</option>
                                    <option value="Cuenta RUT">Cuenta RUT</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="trabajadorNumeroCuenta">Número de Cuenta:</label>
                                <input type="text" name="numero_cuenta" id="trabajadorNumeroCuenta" placeholder="Ej: 123456789" {{ auth()->user()->isAdmin() ? '' : 'readonly' }}>
                            </div>
                            <div class="form-group">
                                <label for="trabajadorAfp">AFP:</label>
                                <input type="text" name="afp" id="trabajadorAfp" placeholder="Ej: Modelo" {{ auth()->user()->isAdmin() ? '' : 'readonly' }}>
                            </div>
                            <div class="form-group">
                                <label for="trabajadorSistemaSalud">Sistema de Salud:</label>
                                <select name="sistema_salud" id="trabajadorSistemaSalud" {{ auth()->user()->isAdmin() ? '' : 'disabled' }}>
                                    <option value="">-- No especificado --</option>
                                    <option value="FONASA">FONASA</option>
                                    <option value="ISAPRE">ISAPRE</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Cambio de turno por un día:</label>
                                <ul id="cambios-turno"></ul>
                                @if(auth()->user()->isAdmin())
                                    <input type="date" id="cambioFecha" aria-label="Fecha del cambio">
                                    <select id="cambioTurno" data-empresa="trabajadorEmpresa" aria-label="Turno para ese día">
                                        <option value="">-- Seleccione un turno --</option>
                                        @foreach($turnos as $turno)
                                            <option value="{{ $turno->id }}" data-empresa-id="{{ $turno->empresa_id }}">{{ $turno->nombre }}</option>
                                        @endforeach
                                    </select>
                                    <button type="button" class="modal-button" id="btn-guardar-cambio">Guardar cambio de turno</button>
                                    <p id="cambio-mensaje" role="status"></p>
                                @endif
                            </div>
                            <p>QR:</p>
                            <img id="trabajadorQR" class="qr-image" src="" alt="Código QR">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    {{-- ✅ BOTONES SOLO PARA ADMIN --}}
                    @if(auth()->user()->isAdmin())
                        <button type="button" class="modal-button-eliminacion" id="btn-abrir-eliminar">Eliminar Trabajador</button>
                        <button type="submit" class="modal-button">Guardar Cambios</button>
                    @endif
                </div>
            </form>
        </div>
    </div>
    {{-- ✅ MODAL CREAR SOLO PARA ADMIN --}}
    @if(auth()->user()->isAdmin())
        <div id="create-modal" class="modal">
            <div class="modal-content">
                <div class="modal-header">
                    <h2>Crear Perfil y QR</h2>
                    <span class="close">&times;</span>
                </div>
                <form id="create-form" method="POST" action="{{ route('trabajadores.store') }}">
                    @csrf
                    <div class="modal-body">
                        <div class="form-columns">
                            {{-- Columna Izquierda --}}
                            <div class="form-column">
                                <div class="form-group">
                                    <label for="empresaInput">Empresa:</label>
                                    <select name="empresa_id" id="empresaInput" required>
                                        <option value="">-- Seleccione una empresa --</option>
                                        {{-- ✅ CAMBIO AQUÍ: Usamos $empresas_activas --}}
                                        @foreach($empresas_activas as $empresa)
                                            <option value="{{ $empresa->id }}">{{ $empresa->nombre }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="nombresInput">Nombres:</label>
                                    <input type="text" name="nombres" id="nombresInput" required>
                                </div>
                                <div class="form-group">
                                    <label for="apellidosInput">Apellidos:</label>
                                    <input type="text" name="apellidos" id="apellidosInput" required>
                                </div>
                                <div class="form-group">
                                    <label for="rutInput">RUT:</label>
                                    <input maxlength="10" type="text" placeholder="RUT sin puntos y con guión" name="rut" id="rutInput" pattern="[0-9]{7,8}-[0-9kK]" title="RUT válido (sin puntos y con guión)" required>
                                </div>
                                <div class="form-group">
                                    <label for="fechaIngresoInput">Fecha de Ingreso:</label>
                                    <input type="date" name="fecha_ingreso" id="fechaIngresoInput" required>
                                </div>
                                <div class="form-group">
                                    <label for="turnoInput">Turno:</label>
                                    <select name="turno_id" id="turnoInput" data-empresa="empresaInput" required>
                                        <option value="">-- Seleccione un turno --</option>
                                        @foreach($turnos as $turno)
                                            <option value="{{ $turno->id }}" data-empresa-id="{{ $turno->empresa_id }}">{{ $turno->nombre }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>


                            {{-- Columna Derecha --}}
                            <div class="form-column">
                                <div class="form-group">
                                    <label>Número Contacto:</label>
                                    <input type="text" name="numero_contacto" placeholder="Ej: +56912345678">
                                </div>
                                <div class="form-group">
                                    <label>Domicilio:</label>
                                    <input type="text" name="domicilio" placeholder="Ej: Av. Siempre Viva 123">
                                </div>
                                <div class="form-group">
                                    <label>Banco:</label>
                                    <select name="banco" class="banco-select">
                                        <option value="">-- No especificado --</option>
                                        <option value="Banco de Chile">Banco de Chile</option>
                                        <option value="Banco Estado">Banco Estado</option>
                                        <option value="Banco Santander">Banco Santander</option>
                                        <option value="Scotiabank">Scotiabank</option>
                                        <option value="Banco BCI">Banco BCI</option>
                                        <option value="Itaú Corpbanca">Itaú Corpbanca</option>
                                        <option value="Banco Bice">Banco Bice</option>
                                        <option value="Banco Security">Banco Security</option>
                                        <option value="Banco Falabella">Banco Falabella</option>
                                        <option value="Banco Ripley">Banco Ripley</option>
                                        <option value="Consorcio">Consorcio</option>
                                        <option value="MACH">MACH</option>
                                        <option value="Mercado Pago">Mercado Pago</option>
                                        <option value="Tenpo">Tenpo</option>
                                        <option value="Otro">Otro</option>
                                    </select>
                                    <input type="text" name="banco_otro" class="banco-otro-input" placeholder="Especifique el banco">
                                </div>
                                <div class="form-group">
                                    <label>Tipo de Cuenta:</label>
                                    <select name="tipo_cuenta">
                                        <option value="">-- No especificado --</option>
                                        <option value="Cuenta Corriente">Cuenta Corriente</option>
                                        <option value="Cuenta Vista">Cuenta Vista</option>
                                        <option value="Cuenta de Ahorro">Cuenta de Ahorro</option>
                                        <option value="Cuenta RUT">Cuenta RUT</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Número de Cuenta:</label>
                                    <input type="text" name="numero_cuenta" placeholder="Ej: 123456789">
                                </div>
                                <div class="form-group">
                                    <label>AFP:</label>
                                    <input type="text" name="afp" placeholder="Ej: Modelo">
                                </div>
                                <div class="form-group">
                                    <label>Sistema de Salud:</label>
                                    <select name="sistema_salud">
                                        <option value="">-- No especificado --</option>
                                        <option value="FONASA">FONASA</option>
                                        <option value="ISAPRE">ISAPRE</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                         <button type="button" class="modal-button cancel-button">Cancelar</button>
                         <button type="submit" class="modal-button">Crear Perfil</button>
                    </div>
                </form>
            </div>
        </div>
        @endif


    {{-- ✅ MODAL ELIMINAR SOLO PARA ADMIN --}}
    @if(auth()->user()->isAdmin())
        <div id="modal-eliminar" class="modal">
            <div class="modal-content">
                <div class="modal-header">
                    <h2>Eliminar Trabajador</h2>
                    <span class="close close-eliminar">&times;</span>
                </div>
                 <div class="modal-body">
                    <p>Para confirmar la eliminación, escribe la palabra <strong>ELIMINAR</strong> a continuación:</p>
                    <input type="text" id="confirmacion-eliminar" placeholder="Escribe la palabra aquí...">
                    <input type="hidden" id="eliminar-trabajador-id" value="">
                </div>
                <div class="modal-footer">
                    <button class="modal-button cancel-button" id="btn-cancelar-eliminar">Cancelar</button>
                    <button id="btn-confirmar-eliminar" class="modal-button-eliminacion">Confirmar Eliminación</button>
                </div>
            </div>
        </div>
        @endif
</main>


{{-- ✅ SCRIPT COMÚN PARA TODOS --}}
<script src="{{ asset('js/selector_turno.js') }}?v={{ filemtime(public_path('js/selector_turno.js')) }}"></script>
<script src="{{ asset('js/editarver.js') }}?v={{ filemtime(public_path('js/editarver.js')) }}"></script>
<script src="{{ asset('js/banco_otro_handler.js') }}?v={{ filemtime(public_path('js/banco_otro_handler.js')) }}"></script>
<script src="{{ asset('js/descargar_qr.js') }}?v={{ filemtime(public_path('js/descargar_qr.js')) }}"></script>
<script src="{{ asset('js/filtrosearch.js') }}?v={{ filemtime(public_path('js/filtrosearch.js')) }}"></script>

{{-- ✅ SCRIPTS SOLO PARA ADMIN --}}
@if(auth()->user()->isAdmin())
    <script src="{{ asset('js/crearperfil.js') }}?v={{ filemtime(public_path('js/crearperfil.js')) }}"></script>
    <script src="{{ asset('js/eliminar_trabajador.js') }}?v={{ filemtime(public_path('js/eliminar_trabajador.js')) }}"></script>
@endif

</body>
</html>