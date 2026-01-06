// public/js/modal_faltantes.js

document.addEventListener('DOMContentLoaded', function() {
    // --- Referencias a elementos del DOM ---
    const btnShowModal = document.getElementById('btn-show-modal');
    const modal = document.getElementById('modal');
    const closeModal = document.querySelector('.close-modal');
    const tablaTrabajadores = document.getElementById('tabla-trabajadores').getElementsByTagName('tbody')[0];
    const modalDateDisplay = document.getElementById('modal-date-display');
    const modalTitle = document.getElementById('modal-title');

    // --- Contenedores de selección ---
    const empresaContainer = document.getElementById('empresa-selection-container');
    const turnoButtonsContainer = document.getElementById('turno-buttons');
    const tipoAsistenciaContainer = document.getElementById('tipo-asistencia-buttons');
    const empresaSelect = document.getElementById('empresa-select');

    // --- Estado de la selección ---
    let empresaSeleccionada = null;
    let turnoSeleccionado = null;
    let tipoSeleccionado = null;

    // Obtener CSRF token
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    // ============================
    // Eventos de apertura y cierre del Modal
    // ============================
    btnShowModal.addEventListener('click', () => {
        modal.style.display = 'block';
        modal.setAttribute('aria-hidden', 'false');
        mostrarFechaActual();
        resetearModal();
    });

    function cerrarModal() {
        modal.style.display = 'none';
        modal.setAttribute('aria-hidden', 'true');
    }

    closeModal.addEventListener('click', cerrarModal);
    window.addEventListener('click', (event) => {
        if (event.target === modal) {
            cerrarModal();
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && modal.style.display === 'block') {
            cerrarModal();
        }
    });

    // ============================
    // Resetear modal al estado inicial
    // ============================
    function resetearModal() {
        empresaSeleccionada = null;
        turnoSeleccionado = null;
        tipoSeleccionado = null;
        
        empresaSelect.value = ""; // Limpiar selección de empresa
        
        // Mostrar solo selector de empresa, ocultar el resto
        empresaContainer.style.display = 'block';
        turnoButtonsContainer.style.display = 'none';
        tipoAsistenciaContainer.style.display = 'none';
        
        tablaTrabajadores.innerHTML = ''; // Limpiar tabla
        modalTitle.textContent = 'Elegir Empresa';
        
        // Quitar clases 'selected' de todos los botones
        document.querySelectorAll('.btn-turno, .btn-tipo-asistencia').forEach(btn => {
            btn.classList.remove('selected');
        });
    }

    // ============================
    // Mostrar fecha actual
    // ============================
    function mostrarFechaActual() {
        const fecha = new Date();
        const opciones = { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' };
        const fechaFormateada = fecha.toLocaleDateString('es-CL', opciones);
        modalDateDisplay.textContent = 'Fecha: ' + fechaFormateada.charAt(0).toUpperCase() + fechaFormateada.slice(1);
    }

    // ============================
    // Lógica de Selección en Pasos
    // ============================

    // --- Paso 1: Seleccionar Empresa ---
    empresaSelect.addEventListener('change', () => {
        empresaSeleccionada = empresaSelect.value;
        if (empresaSeleccionada) {
            empresaContainer.style.display = 'none';
            turnoButtonsContainer.style.display = 'flex'; // Usar flex para centrar
            modalTitle.textContent = 'Elegir Turno';
        }
    });

    // --- Paso 2: Seleccionar Turno ---
    document.querySelectorAll('.btn-turno').forEach(btn => {
        btn.addEventListener('click', () => {
            turnoSeleccionado = btn.getAttribute('data-turno');
            
            document.querySelectorAll('.btn-turno').forEach(b => b.classList.remove('selected'));
            btn.classList.add('selected');
            
            turnoButtonsContainer.style.display = 'none';
            tipoAsistenciaContainer.style.display = 'flex'; // Usar flex para centrar
            modalTitle.textContent = 'Elegir Tipo de Asistencia';
        });
    });

    // --- Paso 3: Seleccionar Tipo de Asistencia y Cargar Datos ---
    document.querySelectorAll('.btn-tipo-asistencia').forEach(btn => {
        btn.addEventListener('click', () => {
            tipoSeleccionado = btn.getAttribute('data-tipo');
            
            document.querySelectorAll('.btn-tipo-asistencia').forEach(b => b.classList.remove('selected'));
            btn.classList.add('selected');
            
            cargarTrabajadoresSinRegistro();
        });
    });

    // ============================
    // Cargar trabajadores sin registro (FETCH API)
    // ============================
    function cargarTrabajadoresSinRegistro() {
        if (!empresaSeleccionada || !turnoSeleccionado || !tipoSeleccionado) {
            mostrarError('Debe seleccionar empresa, turno y tipo de registro.');
            return;
        }

        tablaTrabajadores.innerHTML = '<tr><td colspan="3" style="text-align: center;">Cargando...</td></tr>';
        
        // --- CAMBIO CLAVE: Se añade empresa_id a la URL ---
        const url = `/asistencia/faltantes?empresa_id=${empresaSeleccionada}&turno=${turnoSeleccionado}&tipo=${tipoSeleccionado}`;
        
        fetch(url, {
            method: 'GET',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            }
        })
        .then(response => {
            if (!response.ok) {
                return response.json().then(err => {
                    throw new Error(err.message || 'Error en la respuesta del servidor');
                });
            }
            return response.json();
        })
        .then(data => {
            if (data.success) {
                mostrarTrabajadores(data); // Pasamos todos los datos
            } else {
                mostrarError(data.message || 'No se pudieron cargar los trabajadores');
            }
        })
        .catch(error => {
            console.error('Error al cargar trabajadores:', error);
            mostrarError('Error de conexión: ' + error.message);
        });
    }

    // ============================
    // Mostrar trabajadores en la tabla
    // ============================
    function mostrarTrabajadores(data) {
        tablaTrabajadores.innerHTML = '';

        const { trabajadores, total_faltantes, total_trabajadores, fecha_consulta } = data;
        const turnoTexto = turnoSeleccionado === 'dia' ? 'Día' : 'Noche';
        const tipoTexto = tipoSeleccionado.replace('_', ' ').toUpperCase();
        
        modalTitle.textContent = 
            `Faltantes de ${tipoTexto} - Turno ${turnoTexto} (${total_faltantes}/${total_trabajadores})`;
        
        if (fecha_consulta) {
            const fechaObj = new Date(fecha_consulta + 'T00:00:00');
            const fechaFormateada = fechaObj.toLocaleDateString('es-CL', { 
                weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' 
            });
            modalDateDisplay.textContent = `Fecha de registro: ${fechaFormateada.charAt(0).toUpperCase() + fechaFormateada.slice(1)}`;
        }

        if (!trabajadores || trabajadores.length === 0) {
            const row = tablaTrabajadores.insertRow();
            row.innerHTML = `
                <td colspan="3">
                    <div style="padding: 20px; text-align: center;">
                        <span style="font-size: 24px; color: #0f6e1c;">✓</span><br>
                        <strong style="color: #0f6e1c;">Todos los trabajadores han registrado su ${tipoTexto}</strong>
                    </div>
                </td>`;
            return;
        }

        trabajadores.forEach(trabajador => {
            const row = tablaTrabajadores.insertRow();
            row.innerHTML = `
                <td>${trabajador.nombres}</td>
                <td>${trabajador.apellidos}</td>
                <td>${trabajador.rut}</td>`;
        });
    }

    // ============================
    // Función auxiliar para mostrar errores
    // ============================
    function mostrarError(mensaje) {
        tablaTrabajadores.innerHTML = `
            <tr>
                <td colspan="3" style="text-align: center; color: red; padding: 20px;">
                    <strong>⚠ ${mensaje}</strong>
                </td>
            </tr>`;
    }
});
