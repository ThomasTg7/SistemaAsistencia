// public/js/eliminar_trabajador.js

document.addEventListener('DOMContentLoaded', function() {
    const modalEliminar = document.getElementById('modal-eliminar');
    const btnAbrirEliminar = document.getElementById('btn-abrir-eliminar');
    const btnCerrarEliminar = document.querySelector('.close-eliminar');
    const btnCancelarEliminar = document.getElementById('btn-cancelar-eliminar');
    const btnConfirmarEliminar = document.getElementById('btn-confirmar-eliminar');
    const inputConfirmacion = document.getElementById('confirmacion-eliminar');
    const inputTrabajadorId = document.getElementById('eliminar-trabajador-id');

    // Obtener CSRF token
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    // Abrir modal de eliminar
    if (btnAbrirEliminar) {
        btnAbrirEliminar.addEventListener('click', function() {
            modalEliminar.style.display = 'block';
            inputConfirmacion.value = ''; // Limpiar el input de clave al abrir
            btnConfirmarEliminar.disabled = false; // Asegurar que el botón esté habilitado
        });
    }

    // Cerrar modal con X
    if (btnCerrarEliminar) {
        btnCerrarEliminar.addEventListener('click', function() {
            modalEliminar.style.display = 'none';
        });
    }

    // Cerrar modal con botón cancelar
    if (btnCancelarEliminar) {
        btnCancelarEliminar.addEventListener('click', function() {
            modalEliminar.style.display = 'none';
        });
    }

    // Cerrar modal al hacer clic fuera
    window.addEventListener('click', function(event) {
        if (event.target === modalEliminar) {
            modalEliminar.style.display = 'none';
        }
    });

    // Confirmar eliminación
    if (btnConfirmarEliminar) {
        btnConfirmarEliminar.addEventListener('click', function() {
            const clave = inputConfirmacion.value.trim();
            const trabajadorId = inputTrabajadorId.value;

            if (!clave) {
                alert('Por favor, ingresa la clave de confirmación (ELIMINAR)');
                inputConfirmacion.focus(); // Poner foco en el input
                return;
            }

            if (clave !== 'ELIMINAR') { // Verificar la clave aquí mismo
                alert('Clave incorrecta. Debe escribir: ELIMINAR');
                inputConfirmacion.focus();
                return;
            }

            if (!trabajadorId) {
                alert('Error: No se ha seleccionado ningún trabajador');
                return;
            }

            // ✅ CAMBIO: Mensaje de confirmación actualizado
            const confirmacion = confirm('¿Estás seguro de que deseas eliminar este trabajador?\n\n¡ATENCIÓN!\nSe eliminarán también TODOS sus registros de asistencia.\n\nEsta acción NO se puede deshacer.');

            if (confirmacion) {
                // Deshabilitar botón para evitar doble click
                btnConfirmarEliminar.disabled = true;
                eliminarTrabajador(trabajadorId, clave);
            }
        });
    }

    function eliminarTrabajador(id, clave) {
        fetch('/trabajadores/destroy', {
            method: 'DELETE',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                id: id,
                clave: clave
            })
        })
        .then(response => {
            // Revisar si la respuesta fue exitosa (2xx) o si fue un error (4xx, 5xx)
             if (!response.ok) {
                 // Si no fue OK, intentar leer el JSON de error
                 return response.json().then(err => {
                     // Lanzar un error con el mensaje del servidor o un mensaje genérico
                     throw new Error(err.message || `Error ${response.status}: ${response.statusText}`);
                 });
             }
             // Si fue OK, leer el JSON de éxito
             return response.json();
         })
        .then(data => {
            // Si la promesa se resuelve sin error, data.success debería ser true
            alert(data.message); // Mostrar mensaje de éxito
            window.location.reload(); // Recargar la página
        })
        .catch(error => {
            console.error('Error en fetch:', error);
            // Mostrar el mensaje de error capturado
            alert('Error al eliminar: ' + error.message);
            // Reactivar el botón si falla
            if(btnConfirmarEliminar) {
                 btnConfirmarEliminar.disabled = false;
            }
        });
    }
});
