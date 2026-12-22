document.addEventListener('DOMContentLoaded', function() {
    const modal = document.getElementById('modal');
    const closeBtn = modal.querySelector('.close');
    const editForm = document.getElementById('editForm');
    const botonesEditar = document.querySelectorAll('.boton-tarjeta[data-id]');

    // Obtener CSRF token
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    // Abrir modal al hacer clic en Ver/Editar
    botonesEditar.forEach(boton => {
        boton.addEventListener('click', function() {
            const trabajadorId = this.getAttribute('data-id');
            cargarDatosTrabajador(trabajadorId);
        });
    });

    // Cerrar modal al hacer clic en X
    closeBtn.addEventListener('click', function() {
        modal.style.display = 'none';
    });

    // Cerrar modal al hacer clic fuera del contenido
    window.addEventListener('click', function(event) {
        if (event.target === modal) {
            modal.style.display = 'none';
        }
    });

    // Función para cargar datos del trabajador vía AJAX
    function cargarDatosTrabajador(id) {
        fetch(`/trabajadores/${id}`, {
            method: 'GET',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            }
        })
        .then(response => {
            if (!response.ok) {
                throw new Error('Error al cargar los datos del trabajador');
            }
            return response.json();
        })
        .then(data => {
            // Llenar el formulario con los datos
            document.getElementById('trabajadorId').value = data.id;
            document.getElementById('trabajadorEmpresa').value = data.empresa_id;
            document.getElementById('trabajadorNombres').value = data.nombres;
            document.getElementById('trabajadorApellidos').value = data.apellidos;
            document.getElementById('trabajadorRut').value = data.rut;
            document.getElementById('trabajadorFechaIngreso').value = data.fecha_ingreso;
            document.querySelectorAll('#modal select[data-empresa]').forEach(filtrarTurnos);
            document.getElementById('trabajadorTurno').value = data.turno_id || '';
            mostrarCambiosTurno(data);
            document.getElementById('trabajadorQR').src = data.qr_code;
            document.getElementById('trabajadorNumeroContacto').value = data.numero_contacto || '';
            document.getElementById('trabajadorDomicilio').value = data.domicilio || '';
            document.getElementById('trabajadorTipoCuenta').value = data.tipo_cuenta || '';
            document.getElementById('trabajadorNumeroCuenta').value = data.numero_cuenta || '';
            document.getElementById('trabajadorAfp').value = data.afp || '';
            document.getElementById('trabajadorSistemaSalud').value = data.sistema_salud || '';

            // ✅ CAMBIO: Lógica para manejar el campo de banco y "Otro"
            const bancoSelect = document.getElementById('trabajadorBanco');
            const bancoOtroInput = document.getElementById('trabajadorBancoOtro');
            const bancoGuardado = data.banco || '';

            // Creamos una lista con los valores de las opciones del select
            const opcionesBanco = Array.from(bancoSelect.options).map(opt => opt.value);

            // Verificamos si el banco guardado está en la lista de opciones
            if (opcionesBanco.includes(bancoGuardado)) {
                // Si está en la lista, lo seleccionamos y ocultamos el campo "Otro"
                bancoSelect.value = bancoGuardado;
                bancoOtroInput.style.display = 'none';
                bancoOtroInput.removeAttribute('required');
                bancoOtroInput.value = '';
            } else if (bancoGuardado) {
                // Si NO está en la lista (y no está vacío), es un banco "Otro"
                bancoSelect.value = 'Otro';
                bancoOtroInput.value = bancoGuardado; // Ponemos el nombre del banco en el input
                bancoOtroInput.style.display = 'block'; // Mostramos el input
                bancoOtroInput.setAttribute('required', 'true');
            } else {
                // Si no hay banco guardado, reseteamos todo
                bancoSelect.value = '';
                bancoOtroInput.style.display = 'none';
                bancoOtroInput.removeAttribute('required');
                bancoOtroInput.value = '';
            }

            // ✅ NUEVO: Guardar el ID en el botón de eliminar (solo si existe - solo admin)
            const eliminarIdInput = document.getElementById('eliminar-trabajador-id');
            if (eliminarIdInput) {
                eliminarIdInput.value = data.id;
            }

            // Mostrar el modal
            modal.style.display = 'block';
        })
        .catch(error => {
            console.error('Error:', error);
            alert('No se pudo cargar la información del trabajador');
        });
    }

    // Cambios de turno por un día
    const listaCambios = document.getElementById('cambios-turno');
    const botonCambio = document.getElementById('btn-guardar-cambio');

    function mostrarCambiosTurno(data) {
        listaCambios.replaceChildren(...data.cambios_turno.map(cambio => {
            const fila = document.createElement('li');
            fila.textContent = `${cambio.fecha.split('-').reverse().join('/')}: ${cambio.turno} `;
            if (botonCambio) {
                const quitar = document.createElement('button');
                quitar.type = 'button';
                quitar.textContent = 'Quitar';
                quitar.addEventListener('click', () => enviarCambio(data.id, `/${cambio.id}`, 'DELETE'));
                fila.append(quitar);
            }
            return fila;
        }));
    }

    async function enviarCambio(id, sufijo, metodo, cuerpo = {}) {
        const mensaje = document.getElementById('cambio-mensaje');
        try {
            const respuesta = await fetch(`/trabajadores/${id}/cambios-turno${sufijo}`, {
                method: metodo,
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify(cuerpo)
            });
            const datos = await respuesta.json();
            mensaje.textContent = datos.errors ? Object.values(datos.errors).flat().join(' ') : datos.message;
            if (respuesta.ok) {
                const actual = await fetch(`/trabajadores/${id}`, { headers: { 'Accept': 'application/json' } });
                mostrarCambiosTurno(await actual.json());
            }
        } catch (error) {
            mensaje.textContent = 'No se guardó: sin conexión con el servidor.';
        }
    }

    if (botonCambio) {
        botonCambio.addEventListener('click', () => enviarCambio(document.getElementById('trabajadorId').value, '', 'POST', {
            fecha: document.getElementById('cambioFecha').value,
            turno_id: document.getElementById('cambioTurno').value
        }));
    }

    // Enviar formulario de edición (solo si no está en modo readonly)
    editForm.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const formData = new FormData(editForm);
        
        fetch(editForm.action, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            },
            body: formData
        })
        .then(response => {
            if (!response.ok) {
                return response.json().then(err => {
                    throw err;
                });
            }
            return response.json();
        })
        .then(data => {
            alert('Trabajador actualizado correctamente');
            window.location.reload();
        })
        .catch(error => {
            console.error('Error:', error);
            if (error.errors) {
                let errorMessages = Object.values(error.errors).flat().join('\n');
                alert('Errores de validación:\n' + errorMessages);
            } else {
                alert(error.message || 'Error al actualizar el trabajador');
            }
        });
    });
});

// Función para cerrar el modal
function closeModalFunction() {
    document.getElementById('modal').style.display = 'none';
    window.location.reload();
}

// Función para abrir el selector de fecha
function openDatePicker() {
    document.getElementById('trabajadorFechaIngreso').showPicker();
}
