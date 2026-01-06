// public/js/registro_extraordinario.js

document.addEventListener('DOMContentLoaded', function() {
    // --- Elementos del DOM ---
    const btnShowExtraModal = document.getElementById('btn-show-extra-modal');
    const extraModal = document.getElementById('extra-modal');
    const btnCloseExtraModal = extraModal.querySelector('.close-extra-modal');
    const extraForm = document.getElementById('extra-form');
    const feedbackDiv = document.getElementById('extra-feedback');

    // --- Obtener CSRF token ---
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    // ============================
    // ABRIR Y CERRAR MODAL
    // ============================
    function openModal() {
        extraModal.style.display = 'flex';
        extraModal.setAttribute('aria-hidden', 'false');
    }

    function closeModal() {
        extraModal.style.display = 'none';
        extraModal.setAttribute('aria-hidden', 'true');
        resetModal(); // Limpiar al cerrar
    }

    function resetModal() {
        extraForm.reset();
        feedbackDiv.style.display = 'none';
        feedbackDiv.innerHTML = ''; // Cambiado de textContent para limpiar el HTML
        feedbackDiv.className = 'feedback-message';
    }

    btnShowExtraModal.addEventListener('click', openModal);
    btnCloseExtraModal.addEventListener('click', closeModal);

    // Cerrar al hacer clic fuera
    window.addEventListener('click', (event) => {
        if (event.target === extraModal) {
            closeModal();
        }
    });

    // Cerrar con tecla Escape
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && extraModal.style.display === 'flex') {
            closeModal();
        }
    });

    // ============================
    // MANEJAR ENVÍO DEL FORMULARIO
    // ============================
    extraForm.addEventListener('submit', function(event) {
        event.preventDefault(); // Evitar recarga de página

        const formData = new FormData(extraForm);
        const data = Object.fromEntries(formData.entries());

        feedbackDiv.style.display = 'none';

        fetch('/asistencia/registrar-extraordinario', {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify(data)
        })
        .then(response => {
            if (response.status === 419) {
                throw new Error('La sesión ha expirado. Por favor, recarga la página.');
            }
            return response.json().then(result => ({ ok: response.ok, result }));
        })
        .then(({ ok, result }) => {
            if (ok) {
                showFeedback(result, 'success');
                extraForm.reset();
            } else {
                showFeedback(result.message, 'error');
            }
        })
        .catch(error => {
            console.error('Error en el registro extraordinario:', error);
            showFeedback(error.message || 'No se pudo conectar con el servidor.', 'error');
        });
    });

    // ============================
    // FUNCIÓN PARA MOSTRAR MENSAJES (MODIFICADA)
    // ============================
    function showFeedback(response, type) {
        // ✅ CAMBIO: Se elimina la línea de guiones y se reestructura con párrafos.
        if (type === 'success' && response.data) {
            const data = response.data;
            feedbackDiv.innerHTML = `
                <p style="margin-bottom: 0.5rem;"><strong>${response.message}</strong></p>
                <p style="text-align: left; margin: 0;">
                    <strong>TIPO:</strong> ${data.tipo}<br>
                    <strong>Nombres:</strong> ${data.nombres}<br>
                    <strong>Apellidos:</strong> ${data.apellidos}<br>
                    <strong>RUT:</strong> ${data.rut}
                </p>
            `;
        } else {
            // Para errores, se mantiene el mensaje simple
            feedbackDiv.textContent = response;
        }

        feedbackDiv.className = `feedback-message ${type}`;
        feedbackDiv.style.display = 'block';
    }
});

