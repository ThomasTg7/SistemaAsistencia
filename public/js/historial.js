// Correcciones del historial (administrador).
const formCorregir = document.getElementById('form-corregir');
const formEliminar = document.getElementById('form-eliminar');

function alternarAnular() {
    const anular = formCorregir.elements.anular.checked;
    ['ingreso', 'salida', 'extra'].forEach((campo) => { formCorregir.elements[campo].disabled = anular; });
    formCorregir.querySelector('[type=submit]').textContent = anular ? 'Anular jornada' : 'Guardar corrección';
}
formCorregir.elements.anular.addEventListener('change', alternarAnular);

document.addEventListener('click', (evento) => {
    const boton = evento.target.closest('[data-corregir]');
    if (!boton) return;
    const { persona, dia, tieneExtras, ...valores } = JSON.parse(boton.dataset.corregir);
    formCorregir.reset();
    formCorregir.querySelector('.error').textContent = '';
    for (const [campo, valor] of Object.entries(valores)) formCorregir.elements[campo].value = valor;
    document.getElementById('corregir-quien').textContent = `${persona}. Turno del ${dia}.`;
    document.getElementById('campo-extra').hidden = !tieneExtras;
    alternarAnular();
    document.getElementById('dialogo-corregir').showModal();
});

enviarFormulario(formCorregir, ({ id, anular, ingreso, salida, extra, motivo, password }) => anular
    ? [`/jornadas/${id}/anular`, 'POST', { motivo, password }]
    : [`/jornadas/${id}`, 'PUT', { ingreso, salida: salida || null, extra: extra || null, motivo, password }]);

document.getElementById('abrir-eliminar').addEventListener('click', () => {
    formEliminar.reset();
    formEliminar.querySelector('.error').textContent = '';
    document.getElementById('dialogo-eliminar').showModal();
});
enviarFormulario(formEliminar, (datos) => ['/historial-asistencia/eliminar-todo', 'DELETE', datos]);
