document.addEventListener('DOMContentLoaded', function() {
    // Seleccionamos TODOS los menús desplegables de banco
    const selectoresBanco = document.querySelectorAll('.banco-select');

    // Función para manejar la visibilidad del campo de texto
    const manejarVisibilidadInputOtro = (selectElement) => {
        // El input 'otro' es el elemento que sigue inmediatamente al select
        const inputOtro = selectElement.nextElementSibling;
        
        if (selectElement.value === 'Otro') {
            inputOtro.style.display = 'block'; // Muestra el input
            inputOtro.setAttribute('required', 'true'); // Lo hace obligatorio si se selecciona "Otro"
        } else {
            inputOtro.style.display = 'none'; // Oculta el input
            inputOtro.removeAttribute('required'); // Le quita el 'required'
            inputOtro.value = ''; // Limpia cualquier texto que tuviera
        }
    };

    // Aplicamos un 'escuchador' a cada menú desplegable de banco
    selectoresBanco.forEach(selector => {
        selector.addEventListener('change', () => {
            manejarVisibilidadInputOtro(selector);
        });
    });
});