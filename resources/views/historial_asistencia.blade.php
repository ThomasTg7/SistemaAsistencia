@php
    \Carbon\Carbon::setLocale('es');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Historial de Asistencia</title>
    <link rel="stylesheet" href="{{ asset('css/styles4.css') }}" />
    <link rel="icon" href="{{ asset('favicon.ico') }}" type="image/x-icon">
    <meta name="csrf-token" content="{{ csrf_token() }}">
</head>
<body>
    <header>
        <h1 class="page-title">Historial de Asistencia</h1>
    </header>


    <main>
        <section class="search-section">
            <a href="{{ route('inicio') }}" class="back-button">
                ← Volver
                <svg xmlns="http://www.w3.org/2000/svg" class="icon-house" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9 22V12h6v10"/>
                </svg>
            </a>
            
            <div class="search-group">
                <select id="empresa-filter" class="filter-select">
                    <option value="">-- Todas las Empresas --</option>
                    @foreach($empresas as $empresa)
                        <option value="{{ $empresa->id }}">{{ $empresa->nombre }}</option>
                    @endforeach
                </select>


                <input type="text" id="search-bar" class="search-bar" placeholder="Buscar trabajador por RUT..." />
            </div>
        </section>


        {{-- ✅ SECCIÓN COMPLETA SOLO VISIBLE PARA ADMIN --}}
        @if(auth()->user()->isAdmin())
            <section class="descarga-section">
                <div class="botones-contenedor">
                    <button 
                        id="btn-descargar-completo" 
                        data-base-url="{{ route('historial.excel', ['turno' => 'todos']) }}"
                        data-tipo="completo">
                        Descargar Registro Completo
                    </button>
                    <button 
                        id="btn-descargar-bruto" 
                        data-base-url="{{ route('historial.excel', ['turno' => 'bruto']) }}"
                        data-tipo="bruto">
                        Descargar Registro Bruto
                    </button>
                    
                    {{-- ===== BOTÓN MODIFICADO CON NUEVA ESTRUCTURA E ÍCONOS ===== --}}
                    <button class="boton-ver-tabla" onclick="window.location.href='{{ route('tabla.asistencias.index') }}'">
                        <span class="tabla-icon-wrapper">
                            <svg class="tabla-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.375 19.5h17.25m-17.25 0a1.125 1.125 0 0 1-1.125-1.125V5.625c0-.621.504-1.125 1.125-1.125h17.25c.621 0 1.125.504 1.125 1.125v12.75c0 .621-.504 1.125-1.125 1.125M3.375 19.5h17.25m-17.25 0v-4.5m17.25 4.5v-4.5m0 0H3.375m0 0h17.25m-17.25 0V9.75h17.25V15M3.375 9.75v-4.5m17.25 4.5v-4.5m0 0H3.375" />
                            </svg>
                        </span>
                        <span class="tabla-text">Ver Tabla de Asistencias</span>
                        <svg class="flecha-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                          <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                        </svg>
                    </button>
                    {{-- ===== FIN DEL BOTÓN MODIFICADO ===== --}}
                </div>
                <button class="boton-eliminar-registros" id="btn-abrir-eliminar-asistencia">Eliminar TODOS Los Registros</button>
            </section>
        @endif


        <section class="profiles-section" id="profiles-container">
            @foreach($trabajadores as $trabajador)
                <div class="profile-card" data-rut="{{ $trabajador->rut }}" data-empresa-id="{{ $trabajador->empresa_id }}">
                    <h2>{{ $trabajador->nombres }} {{ $trabajador->apellidos }}</h2>
                    <p><strong>Empresa:</strong> {{ $trabajador->empresa->nombre ?? 'Sin Asignar' }}</p>
                    <p><strong>RUT:</strong> {{ $trabajador->rut }}</p>
                    <p><strong>Turno:</strong> {{ ucfirst($trabajador->turno) }}</p>
                    <button class="view-button" onclick="verDetalles('{{ $trabajador->rut }}')">Ver</button>
                    <button class="view-button" onclick="abrirModalCalcular('{{ $trabajador->rut }}')">Calcular Asistencia</button>
                </div>
            @endforeach
        </section>
    </main>


    <div class="modal" id="details-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Detalles del Trabajador</h2>
                <button class="close" onclick="cerrarModal()">×</button>
            </div>
            <div class="modal-body">
                <div id="filtros-detalle">
                    <label for="anio-select-detalle">Año:</label>
                    <select id="anio-select-detalle" name="anio">
                        <option value="">Todos</option>
                        @for($year = 2025; $year <= 2030; $year++)
                            <option value="{{ $year }}">{{ $year }}</option>
                        @endfor
                    </select>


                    <label for="mes-select-detalle">Mes:</label>
                    <select id="mes-select-detalle" name="mes">
                        <option value="">Todos</option>
                        @for($m = 1; $m <= 12; $m++)
                            <option value="{{ $m }}">{{ ucfirst(\Carbon\Carbon::create()->month($m)->translatedFormat('F')) }}</option>
                        @endfor
                    </select>


                    <label for="dia-select-detalle">Día:</label>
                    <select id="dia-select-detalle" name="dia">
                        <option value="">Todos</option>
                        @for($d = 1; $d <= 31; $d++)
                            <option value="{{ $d }}">{{ $d }}</option>
                        @endfor
                    </select>


                    <button type="button" id="btn-filtrar-detalle">Filtrar</button>
                </div>
                <div id="modal-content-details"></div>
            </div>
        </div>
    </div>


    <div class="modal" id="calcular-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Calcular Asistencia</h2>
                <button class="close" onclick="cerrarModalCalcular()">×</button>
            </div>
            <form id="calcular-form">
                <div class="modal-body">
                    <div class="form-group">
                        <label for="fecha-inicio">Fecha de Inicio:</label>
                        <input type="date" id="fecha-inicio" name="fecha_inicio" required>
                    </div>
                    <div class="form-group">
                        <label for="fecha-fin">Fecha de Fin:</label>
                        <input type="date" id="fecha-fin" name="fecha_fin" required>
                    </div>
                    <div id="resultado-calculo"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="modal-button" onclick="enviarCalculo()">Calcular</button>
                </div>
            </form>
        </div>
    </div>


    {{-- ✅ MODAL DE ELIMINACIÓN SOLO PARA ADMIN --}}
    @if(auth()->user()->isAdmin())
        <div id="modal-eliminar-asistencia" class="modal-eliminar">
            <div class="modal-content-eliminar">
                <span class="close-eliminar close-eliminar-asistencia">&times;</span>
                <h2>Eliminar Todos los Registros</h2>
                <p>Para eliminar por completo los registros, escriba <strong>ELIMINAR</strong> a continuación:</p>
                <input type="password" id="confirmacion-eliminar-asistencia" class="input-eliminar" placeholder="Clave">
                <div class="botones-modal-eliminar">
                    <button id="btn-confirmar-eliminar-asistencia" class="boton-eliminar-modal">Descargar y Eliminar</button>
                    <button class="boton-cancelar-modal" id="btn-cancelar-eliminar-asistencia">Cancelar</button>
                </div>
            </div>
        </div>
    @endif


    <script src="{{ asset('js/funciones_historial.js') }}"></script>
</body>
</html>
