// Pantalla de turnos.
const dialogoTurno = document.getElementById('dialogo-turno');
const formTurno = document.getElementById('form-turno');
const formCopiar = document.getElementById('form-copiar');

/** Mismo criterio que el servidor: la primera ocurrencia después de la hora anterior. */
function describirTurno(entrada, salida, extras) {
    if (!entrada || !salida) return 'Completa entrada y salida.';
    if (entrada === salida) return 'La entrada y la salida no pueden ser iguales.';
    const dias = ['lunes', 'martes', 'miércoles'];
    const diaSalida = salida < entrada ? 1 : 0;
    const texto = `Entra lunes ${entrada}, sale ${dias[diaSalida]} ${salida}`;
    if (!extras) return `${texto}, sin horas extra`;
    if (extras === salida) return 'Las horas extra deben terminar después de la salida.';
    return `${texto}, extras hasta ${dias[diaSalida + (extras < salida ? 1 : 0)]} ${extras}`;
}

function actualizarVistaPrevia() {
    const { hora_entrada, hora_salida, extras_hasta } = formTurno.elements;
    document.getElementById('vista-previa').textContent = describirTurno(hora_entrada.value, hora_salida.value, extras_hasta.value);
}

function abrirTurno(titulo, valores) {
    formTurno.reset();
    formTurno.querySelector('.error').textContent = '';
    formTurno.elements.id.value = '';
    for (const [campo, valor] of Object.entries(valores)) formTurno.elements[campo].value = valor;
    document.getElementById('titulo-turno').textContent = titulo;
    actualizarVistaPrevia();
    dialogoTurno.showModal();
}

formTurno.addEventListener('input', actualizarVistaPrevia);
enviarFormulario(formTurno, ({ id, ...datos }) => {
    datos.extras_hasta ||= null;
    return id ? [`/turnos/${id}`, 'PUT', datos] : ['/turnos', 'POST', datos];
});
enviarFormulario(document.getElementById('form-empresa'), (datos) => ['/configuracion-turnos/crear-empresa', 'POST', datos]);
enviarFormulario(formCopiar, ({ destino_id, origen_id }) => [`/empresas/${destino_id}/copiar-turnos`, 'POST', { origen_id }]);

document.addEventListener('click', async (evento) => {
    const boton = evento.target.closest('button');
    if (!boton) return;
    const { abrir, nuevoTurno, editarTurno, copiar, nombre, accion, confirmar } = boton.dataset;

    if (abrir) document.getElementById(abrir).showModal();
    if (nuevoTurno) abrirTurno('Agregar turno', { empresa_id: nuevoTurno });
    if (editarTurno) abrirTurno('Editar turno', JSON.parse(editarTurno));
    if (copiar) {
        formCopiar.elements.destino_id.value = copiar;
        document.getElementById('destino-copia').textContent = nombre;
        const opciones = [...formCopiar.elements.origen_id.options];
        opciones.forEach((o) => { o.hidden = o.disabled = o.value === copiar; });
        formCopiar.elements.origen_id.value = opciones.find((o) => !o.disabled).value;
        document.getElementById('dialogo-copiar').showModal();
    }
    if (accion && (!confirmar || confirm(confirmar))) {
        boton.disabled = true;
        const r = await api(accion, 'POST', {});
        if (r.ok) return recargarCon(r.datos.message);
        boton.disabled = false;
        avisar(r.datos.message, 'error');
    }
});
