document.addEventListener('DOMContentLoaded', () => {
    const openModalBtn = document.getElementById('account-settings-btn');
    const closeModalBtn = document.getElementById('close-modal-btn');
    const modal = document.getElementById('account-modal');
    const passwordForm = document.getElementById('change-password-form');
    const feedbackDiv = document.getElementById('password-feedback');
    const targetUsuarioSelect = document.getElementById('target_usuario');
    const currentPasswordGroup = document.getElementById('current-password-group');
    const currentPasswordInput = document.getElementById('current_password');

    // --- Abrir el modal ---
    if (openModalBtn) {
        openModalBtn.addEventListener('click', () => {
            modal.style.display = 'flex';
        });
    }

    // --- Cerrar el modal ---
    function closeModal() {
        modal.style.display = 'none';
        if (passwordForm) {
            passwordForm.reset();
        }
        if (feedbackDiv) {
            feedbackDiv.style.display = 'none';
            feedbackDiv.textContent = '';
            feedbackDiv.className = 'feedback-message';
        }
        // Restaurar visibilidad del campo contraseña actual
        if (currentPasswordGroup) {
            currentPasswordGroup.style.display = 'block';
            currentPasswordInput.required = true;
        }
    }

    if (closeModalBtn) {
        closeModalBtn.addEventListener('click', closeModal);
    }

    window.addEventListener('click', (event) => {
        if (event.target === modal) {
            closeModal();
        }
    });
    
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && modal.style.display === 'flex') {
            closeModal();
        }
    });

    // ✅ NUEVO: Manejar cambio en el selector de usuario
    if (targetUsuarioSelect) {
        targetUsuarioSelect.addEventListener('change', (event) => {
            const selectedUser = event.target.value;
            
            if (selectedUser === '') {
                // Si selecciona "Mi Cuenta", mostrar campo de contraseña actual
                currentPasswordGroup.style.display = 'block';
                currentPasswordInput.required = true;
            } else {
                // Si selecciona otro usuario, ocultar campo de contraseña actual
                currentPasswordGroup.style.display = 'none';
                currentPasswordInput.required = false;
                currentPasswordInput.value = ''; // Limpiar el campo
            }
        });
    }

    // --- Manejar el envío del formulario de cambio de contraseña ---
    if (passwordForm) {
        passwordForm.addEventListener('submit', async (event) => {
            event.preventDefault();

            const formData = new FormData(passwordForm);
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            feedbackDiv.style.display = 'none';

            try {
                const response = await fetch('/password/change', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                    },
                    body: formData,
                });

                const result = await response.json();

                if (!response.ok) {
                    const message = result.message || 'Ocurrió un error.';
                    showFeedback(message, 'error');
                } else {
                    showFeedback(result.message, 'success');
                    passwordForm.reset();
                    
                    // ✅ Restaurar visibilidad del campo contraseña actual después del reset
                    if (currentPasswordGroup) {
                        currentPasswordGroup.style.display = 'block';
                        currentPasswordInput.required = true;
                    }
                }

            } catch (error) {
                console.error('Error al cambiar la contraseña:', error);
                showFeedback('No se pudo conectar con el servidor. Inténtalo de nuevo.', 'error');
            }
        });
    }

    function showFeedback(message, type) {
        feedbackDiv.textContent = message;
        feedbackDiv.className = `feedback-message ${type}`;
        feedbackDiv.style.display = 'block';
    }
});
