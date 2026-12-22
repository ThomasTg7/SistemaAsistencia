// public/js/crearperfil.js

document.addEventListener('DOMContentLoaded', function() {
    const createModal = document.getElementById('create-modal');
    const createButton = document.querySelector('.create-profile-button');
    const closeBtns = createModal.querySelectorAll('.close');
    const cancelButton = createModal.querySelector('.cancel-button');
    const createForm = document.getElementById('create-form');

    // Obtener CSRF token
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    // Abrir modal de crear
    createButton.addEventListener('click', function() {
        createModal.style.display = 'block';
        createForm.reset();
        filtrarTurnos(document.getElementById('turnoInput'));
    });

    // Cerrar modal con X
    closeBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            createModal.style.display = 'none';
        });
    });

    // Cerrar modal con botón cancelar
    cancelButton.addEventListener('click', function() {
        createModal.style.display = 'none';
    });

    // Cerrar modal al hacer clic fuera
    window.addEventListener('click', function(event) {
        if (event.target === createModal) {
            createModal.style.display = 'none';
        }
    });

    // Validación y formato del RUT en tiempo real
    const rutInput = document.getElementById('rutInput');
    rutInput.addEventListener('input', function(e) {
        let value = e.target.value.replace(/[^0-9kK-]/g, '');
        e.target.value = value;
    });

    // Enviar formulario de creación
    createForm.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const formData = new FormData(createForm);
        
        fetch(createForm.action, {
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
            alert('Trabajador creado correctamente y QR generado');
            window.location.reload();
        })
        .catch(error => {
            console.error('Error:', error);
            if (error.errors) {
                let errorMessages = Object.values(error.errors).flat().join('\n');
                alert('Errores de validación:\n' + errorMessages);
            } else if (error.message) {
                alert('Error: ' + error.message);
            } else {
                alert('Error al crear el trabajador. Verifica que el RUT no esté duplicado.');
            }
        });
    });
});
