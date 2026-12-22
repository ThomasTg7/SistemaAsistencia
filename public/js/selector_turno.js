// Cada selector de turno con data-empresa muestra solo los turnos de la empresa elegida.
function filtrarTurnos(selector) {
    const empresa = document.getElementById(selector.dataset.empresa).value;
    for (const opcion of selector.options) {
        const visible = opcion.value === '' || opcion.dataset.empresaId === empresa;
        opcion.hidden = opcion.disabled = !visible;
    }
    if (selector.selectedOptions[0]?.disabled) selector.value = '';
}

document.querySelectorAll('select[data-empresa]').forEach(selector => {
    document.getElementById(selector.dataset.empresa).addEventListener('change', () => filtrarTurnos(selector));
    filtrarTurnos(selector);
});
