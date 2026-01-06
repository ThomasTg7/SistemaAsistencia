<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configuración de Turnos</title>
    <link rel="stylesheet" href="{{ asset('css/styles5.css') }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
</head>
<body>
    <header>
        <h1 class="page-title">Configuración de Turnos</h1>
    </header>
    <main>
        <section class="description-section">
            <p class="important-description">
                Selecciona una empresa para ver o modificar los horarios de sus turnos. También puedes añadir una nueva empresa si es necesario.
            </p>
        </section>

        <section class="selection-section">
            <div class="input-group-empresa">
                <label for="empresa-select">Configurar Empresa:</label>
                <select id="empresa-select">
                    <option value="">-- Elija una empresa --</option>
                    @foreach($empresas as $empresa)
                        <option value="{{ $empresa->id }}">{{ $empresa->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div class="selection-buttons">
                <button id="btn-abrir-modal-crear-empresa" class="create-empresa-button">Añadir Empresa</button>
                <button id="btn-desactivar-empresa" class="delete-empresa-button" style="display: none;">Desactivar Empresa</button>
            </div>
        </section>

        <section class="form-section" id="form-container" style="display: none;">
            <form id="turnos-form">
                <input type="hidden" name="empresa_id" id="empresa_id_form">

                <fieldset>
                    <legend>Turno Día</legend>
                    <div class="input-row">
                        <div class="input-group">
                            <label for="inicio_turno_dia">Inicio del Turno Regular:</label>
                            <input type="time" id="inicio_turno_dia" name="inicio_turno_dia" required>
                        </div>
                        <div class="input-group">
                            <label for="fin_turno_dia">Fin del Turno Regular:</label>
                            <input type="time" id="fin_turno_dia" name="fin_turno_dia" required>
                        </div>
                    </div>
                    <div class="input-row">
                        <div class="input-group">
                            <label for="inicio_horas_extras_dia">Inicio Horas Extras:</label>
                            {{-- ✅ CAMBIO: Campo de solo lectura --}}
                            <input type="time" id="inicio_horas_extras_dia" name="inicio_horas_extras_dia" readonly>
                        </div>
                        <div class="input-group">
                            <label for="fin_horas_extras_dia">Fin Horas Extras:</label>
                            <input type="time" id="fin_horas_extras_dia" name="fin_horas_extras_dia">
                        </div>
                    </div>
                </fieldset>

                <fieldset>
                    <legend>
                        Turno Noche
                        <span class="tooltip-icon" data-tooltip="El turno de noche comienza un día y termina al día siguiente (ej: 17:00 a 01:00). La hora de fin debe ser siempre después de la medianoche (00:00).">?</span>
                    </legend>
                    <div class="input-row">
                        <div class="input-group">
                            <label for="inicio_turno_noche">Inicio del Turno Regular:</label>
                            <input type="time" id="inicio_turno_noche" name="inicio_turno_noche" required>
                        </div>
                        <div class="input-group">
                            <label for="fin_turno_noche">Fin del Turno Regular:</label>
                            <input type="time" id="fin_turno_noche" name="fin_turno_noche" required>
                        </div>
                    </div>
                    <div class="input-row">
                        <div class="input-group">
                            <label for="inicio_horas_extras_noche">Inicio Horas Extras:</label>
                             {{-- ✅ CAMBIO: Campo de solo lectura --}}
                            <input type="time" id="inicio_horas_extras_noche" name="inicio_horas_extras_noche" readonly>
                        </div>
                        <div class="input-group">
                            <label for="fin_horas_extras_noche">Fin Horas Extras:</label>
                            <input type="time" id="fin_horas_extras_noche" name="fin_horas_extras_noche">
                        </div>
                    </div>
                </fieldset>

                <div class="button-group">
                    <button type="submit">Guardar Configuración</button>
                    <a href="{{ route('inicio') }}" class="back-button">
                        ← Volver
                        <svg xmlns="http://www.w3.org/2000/svg" class="icon-house" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 22V12h6v10"/>
                        </svg>
                    </a>
                </div>
            </form>
        </section>
        
        <div id="loading-message" style="display: none; text-align: center; padding: 20px;">Cargando horarios...</div>
    </main>

    <div id="modal-crear-empresa" class="modal" style="display: none;">
        <div class="modal-content">
            <span class="close" id="close-modal-crear-empresa">&times;</span>
            <h2>Añadir Nueva Empresa</h2>
            <form id="form-crear-empresa">
                <div class="input-group">
                    <label for="nombre_empresa">Nombre de la Empresa:</label>
                    <input type="text" id="nombre_empresa" name="nombre_empresa" required autocomplete="off">
                </div>
                <div class="button-group">
                    <button type="submit">Crear Empresa</button>
                </div>
            </form>
        </div>
    </div>

    <script src="{{ asset('js/configuracion_turnos.js') }}"></script>
</body>
</html>

