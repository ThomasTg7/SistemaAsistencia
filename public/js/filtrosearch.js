document.addEventListener('DOMContentLoaded', function() {
    // Seleccionamos los nuevos elementos de filtro
    const empresaFilter = document.getElementById('empresa-filter');
    const rutSearch = document.getElementById('rut-search');
    const profileCards = document.querySelectorAll('.profile-card');

    // Compara sin puntos, guion ni mayúsculas.
    const soloRut = (texto) => texto.toLowerCase().replace(/[^0-9k]/g, '');

    function filtrarTrabajadores() {
        const empresaSeleccionada = empresaFilter.value;
        const rutBuscado = soloRut(rutSearch.value);

        profileCards.forEach(card => {
            const empresaIdCard = card.getAttribute('data-empresa-id');
            const rutCard = soloRut(card.getAttribute('data-rut'));

            // Comprobar si la tarjeta cumple con ambos filtros
            const coincideEmpresa = (empresaSeleccionada === "") || (empresaIdCard === empresaSeleccionada);
            const coincideRut = rutCard.includes(rutBuscado);

            if (coincideEmpresa && coincideRut) {
                card.style.display = 'block'; // Mostrar tarjeta si cumple ambos criterios
            } else {
                card.style.display = 'none'; // Ocultar tarjeta si no cumple
            }
        });
    }

    // Añadir listeners para que el filtro se active al cambiar la selección o al escribir
    if (empresaFilter) {
        empresaFilter.addEventListener('change', filtrarTrabajadores);
    }
    if (rutSearch) {
        rutSearch.addEventListener('input', filtrarTrabajadores);
    }
});

