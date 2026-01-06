<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tabla de Asistencias - AgroPlus</title>
    <link rel="stylesheet" href="{{ asset('css/styles7.css') }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" type="image/x-icon">
    <meta name="csrf-token" content="{{ csrf_token() }}">
</head>
<body>

<header>
    <h1 class="page-title">Tabla de Registros de Asistencia</h1>
</header>

<main>
    <section class="filter-section">
        <a href="{{ route('historial.index') }}" class="back-button">
            ← Volver al Historial
        </a>
        <form id="filter-form" method="GET" action="{{ route('tabla.asistencias.index') }}">
            <div class="filter-grid">
                <!-- Filtro de Fechas -->
                <div class="filter-item">
                    <label for="fecha_inicio">Desde:</label>
                    <input type="date" name="fecha_inicio" id="fecha_inicio" value="{{ $filtros['fecha_inicio'] ?? '' }}">
                </div>
                <div class="filter-item">
                    <label for="fecha_fin">Hasta:</label>
                    <input type="date" name="fecha_fin" id="fecha_fin" value="{{ $filtros['fecha_fin'] ?? '' }}">
                </div>

                <!-- Filtro de Empresa -->
                <div class="filter-item">
                    <label for="empresa_id">Empresa:</label>
                    <select name="empresa_id" id="empresa_id">
                        <option value="">Todas</option>
                        @foreach($empresas as $empresa)
                            <option value="{{ $empresa->id }}" {{ (isset($filtros['empresa_id']) && $filtros['empresa_id'] == $empresa->id) ? 'selected' : '' }}>
                                {{ $empresa->nombre }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <!-- Filtro de RUT -->
                <div class="filter-item">
                    <label for="rut">RUT:</label>
                    <input type="text" name="rut" id="rut" placeholder="Buscar por RUT..." value="{{ $filtros['rut'] ?? '' }}">
                </div>

                <!-- Filtro de Turno -->
                <div class="filter-item">
                    <label for="turno">Turno:</label>
                    <select name="turno" id="turno">
                        <option value="">Todos</option>
                        <option value="Día" {{ (isset($filtros['turno']) && $filtros['turno'] == 'Día') ? 'selected' : '' }}>Día</option>
                        <option value="Noche" {{ (isset($filtros['turno']) && $filtros['turno'] == 'Noche') ? 'selected' : '' }}>Noche</option>
                    </select>
                </div>

                <!-- Filtro de Tipo -->
                <div class="filter-item">
                    <label for="tipo">Tipo de Registro:</label>
                    <select name="tipo" id="tipo">
                        <option value="">Todos</option>
                        <option value="INGRESO" {{ (isset($filtros['tipo']) && $filtros['tipo'] == 'INGRESO') ? 'selected' : '' }}>Ingreso</option>
                        <option value="SALIDA" {{ (isset($filtros['tipo']) && $filtros['tipo'] == 'SALIDA') ? 'selected' : '' }}>Salida</option>
                        <option value="HORAS EXTRAS" {{ (isset($filtros['tipo']) && $filtros['tipo'] == 'HORAS EXTRAS') ? 'selected' : '' }}>Horas Extras</option>
                    </select>
                </div>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn-filter">Filtrar</button>
                <a href="{{ route('tabla.asistencias.index') }}" class="btn-clear">Limpiar</a>
            </div>
        </form>
    </section>

    <section class="table-section">
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Nombres</th>
                        <th>Apellidos</th>
                        <th>RUT</th>
                        <th>Empresa</th>
                        <th>Turno</th>
                        <th>Fecha</th>
                        <th>Hora</th>
                        <th>Tipo</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($registros as $registro)
                        <tr data-id="{{ $registro->id }}">
                            <td data-label="Nombres">{{ $registro->nombres }}</td>
                            <td data-label="Apellidos">{{ $registro->apellidos }}</td>
                            <td data-label="RUT">{{ $registro->rut }}</td>
                            <td data-label="Empresa">{{ $registro->empresa_nombre }}</td>
                            <td data-label="Turno">{{ $registro->turno }}</td>
                            <td data-label="Fecha">{{ \Carbon\Carbon::parse($registro->fecha)->format('d/m/Y') }}</td>
                            <td data-label="Hora">{{ \Carbon\Carbon::parse($registro->hora)->format('H:i:s') }}</td>
                            <td data-label="Tipo">{{ $registro->tipo }}</td>
                            <td data-label="Acciones" class="actions">
                                <button class="btn-action btn-edit" data-id="{{ $registro->id }}">Editar</button>
                                <button class="btn-action btn-delete" data-id="{{ $registro->id }}">Eliminar</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9">No se encontraron registros con los filtros aplicados.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination-container">
            {{ $registros->appends($filtros)->links() }}
        </div>
    </section>
</main>

<!-- Modal para Editar Registro -->
<div id="edit-modal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Editar Registro</h2>
            <button class="close-modal">&times;</button>
        </div>
        <form id="edit-form">
            <div class="modal-body">
                <div class="form-group">
                    <label for="edit-fecha">Fecha</label>
                    <input type="date" id="edit-fecha" name="fecha" required>
                </div>
                <div class="form-group">
                    <label for="edit-hora">Hora</label>
                    <input type="time" id="edit-hora" name="hora" step="1" required>
                </div>
                <div class="form-group">
                    <label for="edit-tipo">Tipo de Registro</label>
                    <select id="edit-tipo" name="tipo" required>
                        <option value="INGRESO">Ingreso</option>
                        <option value="SALIDA">Salida</option>
                        <option value="HORAS EXTRAS">Horas Extras</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="modal-button cancel-button">Cancelar</button>
                <button type="submit" class="modal-button">Guardar Cambios</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal para Confirmar Eliminación -->
<div id="delete-modal" class="modal">
    <div class="modal-content small-modal">
        <div class="modal-header">
            <h2>Confirmar Eliminación</h2>
            <button class="close-modal">&times;</button>
        </div>
        <div class="modal-body">
            <p>¿Estás seguro de que deseas eliminar este registro de asistencia? Esta acción no se puede deshacer.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="modal-button cancel-button">Cancelar</button>
            <button type="button" id="confirm-delete-button" class="modal-button-eliminacion">Sí, Eliminar</button>
        </div>
    </div>
</div>

<!-- Modal para Confirmar Contraseña -->
<div id="password-modal" class="modal">
    <div class="modal-content small-modal">
        <div class="modal-header">
            <h2 id="password-modal-title">Confirmar Acción</h2>
            <button class="close-modal">&times;</button>
        </div>
        <div class="modal-body">
            <p>Para continuar, por favor ingresa tu contraseña de administrador.</p>
            <div class="form-group">
                <label for="admin-password">Contraseña</label>
                <input type="password" id="admin-password" name="password" required>
            </div>
            <div id="password-feedback" class="feedback-message" style="display: none;"></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="modal-button cancel-button">Cancelar</button>
            <button type="button" id="submit-password-button" class="modal-button">Confirmar</button>
        </div>
    </div>
</div>

<script src="{{ asset('js/tabla_asistencias.js') }}"></script>
</body>
</html>
