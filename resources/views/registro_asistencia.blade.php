<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Registro de Asistencia</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" type="image/x-icon" />
    <link rel="stylesheet" href="{{ asset('css/styles3.css') }}" />
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.2.0/js/all.min.js"></script>
</head>
<body>
    <div class="top-bar">
        <h1>Registro de Asistencia</h1>
    </div>
    
    <div class="container">
        <div class="camera-container">
            <video id="camera-preview" autoplay playsinline></video>
            <div id="overlay">Escaneando...</div>
        </div>
        
        <div class="button-container">
            <button id="btn-ingreso" data-type="ingreso" aria-label="Registrar Ingreso">INGRESO</button>
            <button id="btn-salida" data-type="salida" aria-label="Registrar Salida">SALIDA</button>
            <button id="btn-horas-extras" data-type="horas_extras" aria-label="Registrar Horas Extras">HORAS EXTRAS</button>
        </div>
        
        <div class="manual-input">
            <h2>Ingresar RUT Manualmente</h2>
            <div class="manual-group">
                <input
                    type="text"
                    id="input-rut"
                    placeholder="Escribir RUT SIN puntos y CON guión"
                    aria-label="Ingresar RUT"
                />
                <button id="btn-submit-rut">Registrar</button>
                <a href="{{ route('inicio') }}" class="back-button">
                    ← Volver
                    <svg xmlns="http://www.w3.org/2000/svg" class="icon-house" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 22V12h6v10"/>
                    </svg>
                </a>
            </div>


            <div class="worker-list-section">
                <h2>Opciones Adicionales</h2>
                <div class="additional-options-container">
                    <button id="btn-show-modal" aria-label="Ver Lista de Trabajadores">
                        <i class="fas fa-eye"></i> Ver Faltantes
                    </button>
                    
                    {{-- ✅ BOTÓN SOLO VISIBLE PARA ADMIN --}}
                    @if(auth()->user()->isAdmin())
                        <button id="btn-show-extra-modal" aria-label="Registro Extraordinario">
                            <i class="fas fa-edit"></i> Registro Extraordinario
                        </button>
                    @endif
                </div>
            </div>
        </div>


        {{-- Modal para FALTANTES --}}
        <div id="modal" class="modal" aria-hidden="true" style="display: none;">
            <div class="modal-content">
                <span class="close-modal" aria-label="Cerrar Modal">&times;</span>
                <h2 id="modal-title">Elegir Empresa</h2>
                <div id="modal-date-display" style="margin-bottom: 10px;"></div>
                
                <div id="empresa-selection-container" class="selection-group">
                    <label for="empresa-select">Empresa:</label>
                    <select id="empresa-select">
                        <option value="" disabled selected>-- Seleccione una empresa --</option>
                        @isset($empresas)
                            @foreach($empresas as $empresa)
                                <option value="{{ $empresa->id }}">{{ $empresa->nombre }}</option>
                            @endforeach
                        @endisset
                    </select>
                </div>
                
                <div id="turno-buttons" style="display: none;">
                    <button class="btn-turno" data-turno="dia">Día</button>
                    <button class="btn-turno" data-turno="noche">Noche</button>
                </div>
                
                <div id="tipo-asistencia-buttons" style="display: none;">
                    <button class="btn-tipo-asistencia" data-tipo="ingreso">Ingreso</button>
                    <button class="btn-tipo-asistencia" data-tipo="salida">Salida</button>
                    <button class="btn-tipo-asistencia" data-tipo="horas_extras">Horas Extras</button>
                </div>


                <table id="tabla-trabajadores">
                    <thead>
                        <tr>
                            <th>Nombres</th>
                            <th>Apellidos</th>
                            <th>RUT</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>


        {{-- ✅ MODAL EXTRAORDINARIO SOLO PARA ADMIN --}}
        @if(auth()->user()->isAdmin())
            <!-- ✅ INICIO: Modal EXTRAORDINARIO con nueva estructura -->
            <div id="extra-modal" class="modal" aria-hidden="true" style="display: none;">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2>Registro Extraordinario</h2>
                        <span class="close-extra-modal" aria-label="Cerrar Modal">&times;</span>
                    </div>
                    <form id="extra-form">
                        <div class="modal-body">
                            <div class="form-group">
                                <label for="extra-rut">RUT del Trabajador</label>
                                <input type="text" id="extra-rut" name="rut" placeholder="12345678-9" required>
                            </div>
                            <div class="form-group">
                                <label for="extra-fecha">Fecha del Registro</label>
                                <input type="date" id="extra-fecha" name="fecha" required>
                            </div>
                            <div class="form-group">
                                <label for="extra-hora">Hora del Registro</label>
                                <input type="time" id="extra-hora" name="hora" required>
                            </div>
                            <div class="form-group">
                                <label for="extra-tipo">Tipo de Registro</label>
                                <select id="extra-tipo" name="tipo" required>
                                    <option value="ingreso">Ingreso</option>
                                    <option value="salida">Salida</option>
                                    <option value="horas_extras">Horas Extras</option>
                                </select>
                            </div>
                            <div id="extra-feedback" class="feedback-message" style="display: none;"></div>
                        </div>
                        <div class="modal-footer">
                            <button type="submit" class="btn-submit-extra">Guardar Registro</button>
                        </div>
                    </form>
                </div>
            </div>
            <!-- ✅ FIN: Modal EXTRAORDINARIO con nueva estructura -->
        @endif


        {{-- Modal de AVISO/ERROR --}}
        <div id="errorModal" class="modal-error" aria-hidden="true" style="display:none;">
            <div class="modal-error-content">
                <h2 id="modalTitle">AVISO</h2>
                <p id="errorMessage"></p>
                <button id="btnAceptarError" class="btn-aceptar">ACEPTAR</button>
            </div>
        </div>
    </div>
    
    <script src="{{ asset('js/asistencia.js') }}"></script>
    <script src="{{ asset('js/modal_faltantes.js') }}"></script>
    
    {{-- ✅ SCRIPT DE REGISTRO EXTRAORDINARIO SOLO PARA ADMIN --}}
    @if(auth()->user()->isAdmin())
        <script src="{{ asset('js/registro_extraordinario.js') }}"></script>
    @endif
</body>
</html>
