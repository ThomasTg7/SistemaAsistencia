document.addEventListener('DOMContentLoaded', function() {
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    // Modales
    const editModal = document.getElementById('edit-modal');
    const deleteModal = document.getElementById('delete-modal');
    const passwordModal = document.getElementById('password-modal');

    // Formularios y botones
    const editForm = document.getElementById('edit-form');
    const confirmDeleteButton = document.getElementById('confirm-delete-button');
    const passwordForm = {
        title: document.getElementById('password-modal-title'),
        input: document.getElementById('admin-password'),
        feedback: document.getElementById('password-feedback'),
        submit: document.getElementById('submit-password-button')
    };

    // Variables de estado para manejar la acción pendiente
    let pendingAction = null; // 'update' o 'delete'
    let targetRecordId = null;

    // --- MANEJO GENERAL DE MODALES ---
    const allModals = document.querySelectorAll('.modal');
    allModals.forEach(modal => {
        const closeButtons = modal.querySelectorAll('.close-modal, .cancel-button');
        closeButtons.forEach(button => {
            button.addEventListener('click', () => closeModal(modal));
        });
    });

    window.addEventListener('click', (event) => {
        if (event.target.classList.contains('modal')) {
            closeModal(event.target);
        }
    });
    
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            allModals.forEach(closeModal);
        }
    });

    function openModal(modal) {
        modal.style.display = 'flex';
    }

    function closeModal(modal) {
        modal.style.display = 'none';
        // Resetear el modal de contraseña al cerrar cualquier modal
        passwordForm.input.value = '';
        passwordForm.feedback.style.display = 'none';
    }


    // --- FLUJO DE EDICIÓN ---
    document.querySelectorAll('.btn-edit').forEach(button => {
        button.addEventListener('click', function() {
            targetRecordId = this.dataset.id;
            const row = this.closest('tr');

            // Poblar el formulario de edición con los datos de la fila de la tabla
            const fechaRaw = row.cells[5].textContent.trim().split('/').reverse().join('-');
            const horaRaw = row.cells[6].textContent.trim();
            const tipoRaw = row.cells[7].textContent.trim();

            editModal.querySelector('#edit-fecha').value = fechaRaw;
            editModal.querySelector('#edit-hora').value = horaRaw;
            editModal.querySelector('#edit-tipo').value = tipoRaw;
            
            openModal(editModal);
        });
    });

    editForm.addEventListener('submit', function(event) {
        event.preventDefault();
        pendingAction = 'update';
        passwordForm.title.textContent = 'Confirmar Edición';
        closeModal(editModal);
        openModal(passwordModal);
    });


    // --- FLUJO DE ELIMINACIÓN ---
    document.querySelectorAll('.btn-delete').forEach(button => {
        button.addEventListener('click', function() {
            targetRecordId = this.dataset.id;
            openModal(deleteModal);
        });
    });

    confirmDeleteButton.addEventListener('click', function() {
        pendingAction = 'delete';
        passwordForm.title.textContent = 'Confirmar Eliminación';
        closeModal(deleteModal);
        openModal(passwordModal);
    });

    // --- FLUJO DE CONFIRMACIÓN DE CONTRASEÑA ---
    passwordForm.submit.addEventListener('click', async function() {
        const password = passwordForm.input.value;
        if (!password) {
            showPasswordFeedback('Por favor, ingresa tu contraseña.', 'error');
            return;
        }

        if (pendingAction === 'update') {
            await performUpdate(password);
        } else if (pendingAction === 'delete') {
            await performDelete(password);
        }
    });
    
    // --- FUNCIONES AJAX (ACTUALIZAR Y ELIMINAR) ---
    async function performUpdate(password) {
        const formData = new FormData(editForm);
        formData.append('password', password); // Añadir la contraseña a los datos del formulario
        const data = Object.fromEntries(formData.entries());

        try {
            const response = await fetch(`/historial-asistencia/tabla-asistencias/${targetRecordId}`, {
                method: 'POST', // Usamos POST y simulamos PUT con _method
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    _method: 'PUT',
                    ...data
                })
            });

            const result = await response.json();
            if (!response.ok) throw result;

            alert(result.message);
            window.location.reload();

        } catch (error) {
            showPasswordFeedback(error.message || 'Error desconocido', 'error');
        }
    }

    async function performDelete(password) {
        try {
            const response = await fetch(`/historial-asistencia/tabla-asistencias/${targetRecordId}`, {
                method: 'POST', // Usamos POST y simulamos DELETE con _method
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    _method: 'DELETE',
                    password: password
                })
            });

            const result = await response.json();
            if (!response.ok) throw result;

            alert(result.message);
            window.location.reload();

        } catch (error) {
            showPasswordFeedback(error.message || 'Error desconocido', 'error');
        }
    }

    function showPasswordFeedback(message, type) {
        passwordForm.feedback.textContent = message;
        passwordForm.feedback.className = `feedback-message ${type}`;
        passwordForm.feedback.style.display = 'block';
    }
});
