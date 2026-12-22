// Registro manual del administrador.
const dialogoManual = document.getElementById('dialogo-manual');
const formManual = document.getElementById('form-manual');
const forzar = document.getElementById('manual-forzar');

function pedirMotivo(visible) {
    forzar.hidden = !visible;
    for (const campo of ['fecha_jornada', 'motivo']) {
        formManual.elements[campo].required = visible;
        if (!visible) formManual.elements[campo].value = '';
    }
}

document.getElementById('abrir-manual').addEventListener('click', () => {
    formManual.reset();
    formManual.querySelector('.error').textContent = '';
    pedirMotivo(false);
    dialogoManual.showModal();
});

// Cambiar la marca vuelve a comprobar la ventana del turno.
['rut', 'tipo', 'fecha', 'hora'].forEach((campo) => formManual.elements[campo].addEventListener('input', () => pedirMotivo(false)));

formManual.addEventListener('submit', async (evento) => {
    evento.preventDefault();
    const error = formManual.querySelector('.error');
    const boton = formManual.querySelector('[type=submit]');
    const datos = Object.fromEntries(new FormData(formManual));
    datos.fecha_jornada ||= null;
    datos.motivo ||= null;
    error.textContent = '';
    boton.disabled = true;
    const r = await api('/asistencia/registrar-extraordinario', 'POST', datos);
    boton.disabled = false;

    if (r.ok) {
        dialogoManual.close();
        avisar(`${r.datos.data.nombres} ${r.datos.data.apellidos}: ${r.datos.message}`);
        return;
    }
    error.textContent = r.datos.errors ? Object.values(r.datos.errors).flat().join(' ') : r.datos.message;
    if (r.datos.fuera_de_ventana) {
        pedirMotivo(true);
        formManual.elements.fecha_jornada.value = datos.fecha;
    }
});
