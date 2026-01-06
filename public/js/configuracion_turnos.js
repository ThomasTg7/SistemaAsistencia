document.addEventListener('DOMContentLoaded', function() {
    // --- SELECTORES DE ELEMENTOS ---
    const empresaSelect = document.getElementById('empresa-select');
    const formContainer = document.getElementById('form-container');
    const turnosForm = document.getElementById('turnos-form');
    const loadingMessage = document.getElementById('loading-message');
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    // Elementos del modal para crear empresa
    const modalCrearEmpresa = document.getElementById('modal-crear-empresa');
    const btnAbrirModalCrear = document.getElementById('btn-abrir-modal-crear-empresa');
    const btnCerrarModalCrear = document.getElementById('close-modal-crear-empresa');
    const formCrearEmpresa = document.getElementById('form-crear-empresa');
    const btnDesactivarEmpresa = document.getElementById('btn-desactivar-empresa');

    // Selectores para campos de hora
    const finTurnoDiaInput = document.getElementById('fin_turno_dia');
    const inicioExtrasDiaInput = document.getElementById('inicio_horas_extras_dia');
    const finTurnoNocheInput = document.getElementById('fin_turno_noche');
    const inicioExtrasNocheInput = document.getElementById('inicio_horas_extras_noche');

    // --- EVENT LISTENERS PRINCIPALES ---

    // 1. Escuchar cambios en el menú desplegable de empresas
    empresaSelect.addEventListener('change', function() {
        const empresaId = this.value;
        if (empresaId) {
            cargarHorarios(empresaId);
            btnDesactivarEmpresa.style.display = 'inline-block';
        } else {
            formContainer.style.display = 'none';
            btnDesactivarEmpresa.style.display = 'none';
        }
    });

    // 2. Escuchar el envío del formulario para GUARDAR los horarios
    turnosForm.addEventListener('submit', function(event) {
        event.preventDefault();
        guardarHorarios();
    });

    // 3. Abrir y cerrar el modal para AÑADIR una nueva empresa
    btnAbrirModalCrear.addEventListener('click', () => {
        modalCrearEmpresa.style.display = 'block';
        formCrearEmpresa.reset();
    });
    btnCerrarModalCrear.addEventListener('click', () => modalCrearEmpresa.style.display = 'none');
    window.addEventListener('click', (event) => {
        if (event.target === modalCrearEmpresa) modalCrearEmpresa.style.display = 'none';
    });

    // 4. Escuchar el envío del formulario para CREAR una nueva empresa
    formCrearEmpresa.addEventListener('submit', function(event) {
        event.preventDefault();
        crearNuevaEmpresa();
    });

    // 5. Escuchar el clic en el botón para DESACTIVAR una empresa
    btnDesactivarEmpresa.addEventListener('click', function() {
        const empresaId = empresaSelect.value;
        const nombreEmpresa = empresaSelect.options[empresaSelect.selectedIndex].text;
        if (!empresaId) {
            mostrarMensaje('Por favor, selecciona una empresa para desactivar.', 'error');
            return;
        }
        // Usamos confirm() aquí, pero en producción real, sería mejor un modal personalizado
        if (confirm(`¿Estás seguro de que deseas desactivar la empresa "${nombreEmpresa}"?\n\nEsta acción no eliminará los datos existentes.`)) {
            desactivarEmpresa(empresaId);
        }
    });
    
    // 6. Listeners para actualizar automáticamente el inicio de horas extras
    finTurnoDiaInput.addEventListener('input', () => {
        inicioExtrasDiaInput.value = finTurnoDiaInput.value;
    });
    finTurnoNocheInput.addEventListener('input', () => {
        inicioExtrasNocheInput.value = finTurnoNocheInput.value;
    });


    // --- FUNCIONES LÓGICAS ---

    /**
     * Carga los horarios de la empresa seleccionada desde el servidor.
     */
    function cargarHorarios(empresaId) {
        formContainer.style.display = 'none';
        loadingMessage.style.display = 'block';

        fetch(`/configuracion-turnos/obtener?empresa_id=${empresaId}`, { 
            headers: { 
                'Accept': 'application/json', 
                'X-CSRF-TOKEN': csrfToken 
            } 
        })
        .then(response => {
            if (!response.ok) throw new Error('Error en la respuesta del servidor');
            return response.json();
        })
        .then(result => {
            loadingMessage.style.display = 'none';
            if (result.success) {
                const { dia, noche } = result.data;
                document.getElementById('empresa_id_form').value = empresaId;
                
                // Llenar campos Turno Día
                document.getElementById('inicio_turno_dia').value = dia.inicio_turno.substring(0, 5);
                document.getElementById('fin_turno_dia').value = dia.fin_turno.substring(0, 5);
                document.getElementById('fin_horas_extras_dia').value = dia.fin_horas_extras.substring(0, 5);
                
                // Llenar campos Turno Noche
                document.getElementById('inicio_turno_noche').value = noche.inicio_turno.substring(0, 5);
                document.getElementById('fin_turno_noche').value = noche.fin_turno.substring(0, 5);
                document.getElementById('fin_horas_extras_noche').value = noche.fin_horas_extras.substring(0, 5);

                // Asignar el valor de inicio de extras después de cargar los datos.
                inicioExtrasDiaInput.value = finTurnoDiaInput.value;
                inicioExtrasNocheInput.value = finTurnoNocheInput.value;

                formContainer.style.display = 'block';
            } else {
                mostrarMensaje('Error: ' + result.message, 'error');
            }
        })
        .catch(error => {
            loadingMessage.style.display = 'none';
            console.error('Error al cargar horarios:', error);
            mostrarMensaje('No se pudieron cargar los horarios de la empresa.', 'error');
        });
    }

    /**
     * Guarda los horarios modificados en el servidor.
     */
    function guardarHorarios() {
        const formData = new FormData(turnosForm);
        const data = Object.fromEntries(formData.entries());
        const submitButton = turnosForm.querySelector('button[type="submit"]');

        // Asignar los valores de inicio de HE antes de validar
        data.inicio_horas_extras_dia = inicioExtrasDiaInput.value;
        data.inicio_horas_extras_noche = inicioExtrasNocheInput.value;

        // Validaciones
        const validacionDia = validarHorarios(data.inicio_turno_dia, data.fin_turno_dia, data.inicio_horas_extras_dia, data.fin_horas_extras_dia, 'Día');
        if (!validacionDia.valido) { 
            mostrarMensaje(validacionDia.mensaje, 'error'); 
            return; 
        }

        const validacionNoche = validarHorarios(data.inicio_turno_noche, data.fin_turno_noche, data.inicio_horas_extras_noche, data.fin_horas_extras_noche, 'Noche');
        if (!validacionNoche.valido) { 
            mostrarMensaje(validacionNoche.mensaje, 'error'); 
            return; 
        }

        mostrarMensaje('Guardando configuración...', 'info');
        submitButton.disabled = true;
        submitButton.textContent = 'Guardando...';

        fetch('/configuracion-turnos/actualizar', {
            method: 'POST',
            headers: { 
                'Content-Type': 'application/json', 
                'Accept': 'application/json', 
                'X-CSRF-TOKEN': csrfToken 
            },
            body: JSON.stringify(data)
        })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                mostrarMensaje(result.message, 'success');
            } else {
                let errorMessage = result.message + (result.errors ? '\n\n' + Object.values(result.errors).flat().join('\n') : '');
                mostrarMensaje('Error al guardar: \n' + errorMessage, 'error');
            }
        })
        .catch(error => {
            console.error('Error al guardar:', error);
            mostrarMensaje('Ocurrió un error de red al intentar guardar.', 'error');
        })
        .finally(() => {
            submitButton.disabled = false;
            submitButton.textContent = 'Guardar Configuración';
        });
    }

    /**
     * ✅ FUNCIÓN IMPLEMENTADA
     * Envía la solicitud para crear una nueva empresa.
     */
    function crearNuevaEmpresa() {
        const nombreEmpresaInput = document.getElementById('nombre_empresa');
        const nombreEmpresa = nombreEmpresaInput.value.trim();
        const submitButton = formCrearEmpresa.querySelector('button[type="submit"]');

        if (!nombreEmpresa) {
            mostrarMensaje('El nombre de la empresa no puede estar vacío.', 'error');
            return;
        }

        submitButton.disabled = true;
        submitButton.textContent = 'Creando...';

        fetch('/configuracion-turnos/crear-empresa', {
            method: 'POST',
            headers: { 
                'Content-Type': 'application/json', 
                'Accept': 'application/json', 
                'X-CSRF-TOKEN': csrfToken 
            },
            body: JSON.stringify({ nombre_empresa: nombreEmpresa })
        })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                // Éxito: La empresa se creó
                modalCrearEmpresa.style.display = 'none';
                mostrarMensaje(result.message, 'success');
                
                // Añadir la nueva empresa al select
                const nuevaOpcion = new Option(result.empresa.nombre, result.empresa.id, true, true);
                empresaSelect.appendChild(nuevaOpcion);
                
                // Disparar el evento 'change' para cargar sus horarios
                empresaSelect.dispatchEvent(new Event('change'));
            } else if (result.confirmation_required) {
                // La empresa existe pero está inactiva
                if (confirm(result.message)) {
                    reactivarEmpresa(result.empresa.id);
                }
            } else {
                // Otro error (duplicado, validación, etc.)
                mostrarMensaje(result.message, 'error');
            }
        })
        .catch(error => {
            console.error('Error al crear empresa:', error);
            mostrarMensaje('Ocurrió un error de red al crear la empresa.', 'error');
        })
        .finally(() => {
            submitButton.disabled = false;
            submitButton.textContent = 'Crear Empresa';
            nombreEmpresaInput.value = ''; // Limpiar input
        });
    }

    /**
     * ✅ FUNCIÓN IMPLEMENTADA
     * Envía la solicitud para desactivar una empresa.
     */
    function desactivarEmpresa(empresaId) {
        fetch(`/configuracion-turnos/desactivar/${empresaId}`, {
            method: 'POST', 
            headers: { 
                'Accept': 'application/json', 
                'X-CSRF-TOKEN': csrfToken 
            }
        })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                mostrarMensaje(result.message, 'success');
                
                // Quitar la empresa del select
                const opcionEliminar = empresaSelect.querySelector(`option[value="${empresaId}"]`);
                if (opcionEliminar) {
                    opcionEliminar.remove();
                }
                
                // Resetear la UI
                empresaSelect.value = '';
                formContainer.style.display = 'none';
                btnDesactivarEmpresa.style.display = 'none';
            } else {
                mostrarMensaje(result.message, 'error');
            }
        })
        .catch(error => {
            console.error('Error al desactivar empresa:', error);
            mostrarMensaje('Ocurrió un error de red al desactivar la empresa.', 'error');
        });
    }

    /**
     * ✅ FUNCIÓN IMPLEMENTADA
     * Envía la solicitud para reactivar una empresa (usado por crearNuevaEmpresa).
     */
    function reactivarEmpresa(empresaId) {
        fetch(`/configuracion-turnos/reactivar/${empresaId}`, {
            method: 'POST',
            headers: { 
                'Accept': 'application/json', 
                'X-CSRF-TOKEN': csrfToken 
            }
        })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                modalCrearEmpresa.style.display = 'none';
                mostrarMensaje(result.message, 'success');

                // Añadir la empresa reactivada al select
                const nuevaOpcion = new Option(result.empresa.nombre, result.empresa.id, true, true);
                empresaSelect.appendChild(nuevaOpcion);
                
                // Ordenar alfabéticamente el select (opcional pero recomendado)
                const opciones = Array.from(empresaSelect.options);
                opciones.sort((a, b) => {
                    if (a.value === "") return -1; // "Elija una empresa" siempre primero
                    if (b.value === "") return 1;
                    return a.text.localeCompare(b.text);
                });
                empresaSelect.innerHTML = '';
                opciones.forEach(op => empresaSelect.appendChild(op));
                
                // Seleccionar la opción recién reactivada
                empresaSelect.value = result.empresa.id;

                // Disparar el evento 'change' para cargar sus horarios
                empresaSelect.dispatchEvent(new Event('change'));
            } else {
                mostrarMensaje(result.message, 'error');
            }
        })
        .catch(error => {
            console.error('Error al reactivar empresa:', error);
            mostrarMensaje('Ocurrió un error de red al reactivar la empresa.', 'error');
        });
    }
    
    /**
     * Valida la lógica de los horarios de un turno.
     */
    function validarHorarios(inicioTurno, finTurno, inicioHorasExtras, finHorasExtras, nombreTurno) {
        
        // Validación 1: Si un campo de HE está lleno, el otro también (a menos que no haya HE)
        if ((finHorasExtras && !inicioHorasExtras) || (!finHorasExtras && inicioHorasExtras)) {
             // Excepción: inicioHorasExtras se setea automáticamente, así que puede existir sin finHorasExtras temporalmente
             // Pero si el usuario *ingresó* un fin, el inicio debe estar (y viceversa)
             if (finHorasExtras) { // Si hay fin, debe haber inicio
                return { valido: false, mensaje: `Turno ${nombreTurno}: Debes completar el inicio de las horas extras.` };
             }
             // Si solo hay inicio (auto-seteado) y no hay fin, está bien (significa 0 HE)
        }

        // Validación 2: Lógica del Turno Día
        if (nombreTurno === 'Día') {
            if (finTurno <= inicioTurno) {
                return { valido: false, mensaje: `Turno Día: La hora de fin (${finTurno}) debe ser posterior a la hora de inicio (${inicioTurno}).` };
            }
            // Validar HE solo si se ingresó un fin de HE
            if (finHorasExtras && finHorasExtras <= inicioHorasExtras) {
                return { valido: false, mensaje: `Turno Día: El fin de las horas extras (${finHorasExtras}) debe ser posterior al inicio (${inicioHorasExtras}).` };
            }
        }

        // Validación 3: Lógica del Turno Noche
        if (nombreTurno === 'Noche') {
            if (finTurno >= inicioTurno) {
                return { valido: false, mensaje: `Turno Noche: La hora de fin (${finTurno}) debe ser del día siguiente, por lo tanto, menor que la hora de inicio (${inicioTurno}).` };
            }
            
            // Validar HE solo si se ingresó un fin de HE
            if (finHorasExtras) {
                // Inicio de HE (que es el fin de turno) debe ser después de medianoche
                if (inicioHorasExtras >= '12:00') {
                    return { valido: false, mensaje: `Turno Noche: El inicio de las horas extras (${inicioHorasExtras}) debe ser después de la medianoche (ej: 01:00).` };
                }
                // Fin de HE debe ser después de Inicio de HE
                if (finHorasExtras <= inicioHorasExtras) {
                    return { valido: false, mensaje: `Turno Noche: El fin de las horas extras (${finHorasExtras}) debe ser posterior al inicio (${inicioHorasExtras}).` };
                }
                // Fin de HE no puede ser después del inicio del turno
                if (finHorasExtras >= inicioTurno) {
                    return { valido: false, mensaje: `Turno Noche: El fin de las horas extras (${finHorasExtras}) no puede ser posterior o igual al inicio del turno (${inicioTurno}).` };
                }
            }
        }
        
        return { valido: true };
    }

    /**
     * Muestra una notificación temporal en la parte superior de la pantalla.
     */
    function mostrarMensaje(mensaje, tipo) {
        // Quitar cualquier mensaje anterior
        const mensajeAnterior = document.querySelector('.mensaje-notificacion');
        if (mensajeAnterior) mensajeAnterior.remove();

        const mensajeDiv = document.createElement('div');
        mensajeDiv.className = `mensaje-notificacion mensaje-${tipo}`;
        mensajeDiv.textContent = mensaje;

        // Estilos básicos
        Object.assign(mensajeDiv.style, {
            position: 'fixed',
            top: '20px',
            left: '50%',
            transform: 'translateX(-50%)',
            padding: '15px 30px',
            borderRadius: '8px',
            zIndex: '10000',
            fontSize: '16px',
            fontWeight: '500',
            boxShadow: '0 4px 12px rgba(0,0,0,0.15)',
            maxWidth: '90%',
            textAlign: 'center',
            whiteSpace: 'pre-line',
            color: 'white',
            opacity: '0',
            transition: 'opacity 0.3s ease, top 0.3s ease'
        });

        if (tipo === 'success') mensajeDiv.style.backgroundColor = '#4CAF50';
        else if (tipo === 'error') mensajeDiv.style.backgroundColor = '#f44336';
        else if (tipo === 'info') mensajeDiv.style.backgroundColor = '#2196F3';

        document.body.appendChild(mensajeDiv);

        // Animación de entrada
        setTimeout(() => {
            mensajeDiv.style.opacity = '1';
            mensajeDiv.style.top = '30px';
        }, 10);

        // Desaparición automática (excepto para 'info')
        if (tipo !== 'info') {
            setTimeout(() => {
                mensajeDiv.style.opacity = '0';
                mensajeDiv.style.top = '20px';
                setTimeout(() => { 
                    if (mensajeDiv.parentNode) mensajeDiv.remove(); 
                }, 300); // Esperar a que termine la transición de salida
            }, 5000); // 5 segundos
        }
    }
});
