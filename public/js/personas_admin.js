// Altas, edición, cambios de turno y carga por Excel (administrador).
const formPersona = document.getElementById('form-persona');
const formEliminarPersona = document.getElementById('form-eliminar-persona');
const formImportar = document.getElementById('form-importar');

// ---- Agregar y editar ----
function ajustarTurnos() {
    const { empresa_id: empresa, turno_id: turno } = formPersona.elements;
    for (const opcion of turno.options) opcion.hidden = opcion.disabled = Boolean(opcion.value) && opcion.dataset.empresa !== empresa.value;
    if (turno.selectedOptions[0]?.disabled) turno.value = '';
}
function ajustarBanco() {
    document.getElementById('campo-otro-banco').hidden = formPersona.elements.banco.value !== 'Otro';
}

function abrirPersona(persona = null) {
    abrirDialogo('dialogo-persona');
    const campos = formPersona.elements;
    campos.id.value = '';
    document.getElementById('titulo-persona').textContent = persona ? 'Editar datos' : 'Agregar persona';
    document.getElementById('abrir-eliminar-persona').hidden = !persona;
    campos.rut.readOnly = Boolean(persona);
    for (const opcion of campos.empresa_id.options) {
        opcion.hidden = opcion.disabled = 'desactivada' in opcion.dataset && opcion.value !== String(persona?.empresa_id);
    }
    for (const [campo, valor] of Object.entries(persona ?? {})) campos[campo].value = valor ?? '';
    if (persona?.banco && campos.banco.value !== persona.banco) {
        campos.banco.value = 'Otro';
        campos.banco_otro.value = persona.banco;
    }
    formPersona.querySelector('details').open = false;
    ajustarTurnos();
    ajustarBanco();
}
formPersona.elements.empresa_id.addEventListener('change', ajustarTurnos);
formPersona.elements.banco.addEventListener('change', ajustarBanco);
document.getElementById('agregar-persona').addEventListener('click', () => abrirPersona());

enviarFormulario(formPersona, ({ id, ...datos }) => (id
    ? ['/trabajadores/update', 'PUT', { id, ...datos }]
    : ['/trabajadores', 'POST', datos]),
// Al recargar queda abierta la ficha de la persona nueva, con su QR.
({ trabajador }) => { if (trabajador) history.replaceState(null, '', `#persona-${trabajador.id}`); });

document.getElementById('abrir-eliminar-persona').addEventListener('click', () => {
    const { id, nombres, apellidos } = formPersona.elements;
    formPersona.closest('dialog').close();
    abrirDialogo('dialogo-eliminar-persona');
    formEliminarPersona.elements.id.value = id.value;
    document.getElementById('eliminar-quien').textContent = `${nombres.value} ${apellidos.value}`;
});
enviarFormulario(formEliminarPersona, (datos) => ['/trabajadores/destroy', 'DELETE', datos],
    () => history.replaceState(null, '', location.pathname));

// ---- Ficha: editar y cambiar turno por un día ----
panelFicha.addEventListener('click', async (evento) => {
    const boton = evento.target.closest('button');
    if (boton?.dataset.editarPersona) abrirPersona(JSON.parse(boton.dataset.editarPersona));
    if (boton?.dataset.quitarCambio) {
        boton.disabled = true;
        const r = await api(boton.dataset.quitarCambio, 'DELETE');
        avisar(r.datos.message, r.ok ? 'exito' : 'error');
        if (r.ok) mostrarFicha(); else boton.disabled = false;
    }
});
panelFicha.addEventListener('submit', async (evento) => {
    evento.preventDefault();
    const formulario = evento.target;
    const boton = formulario.querySelector('[type=submit]');
    boton.disabled = true;
    const r = await api(formulario.dataset.cambioTurno, 'POST', Object.fromEntries(new FormData(formulario)));
    boton.disabled = false;
    if (!r.ok) {
        formulario.querySelector('.error').textContent = textoError(r);
        return;
    }
    avisar(r.datos.message);
    mostrarFicha();
});

// ---- Carga por Excel: al elegir el archivo se revisa; solo se guarda al confirmar ----
const revision = document.getElementById('revision');
const errorImportar = formImportar.querySelector('.error');
const botonImportar = formImportar.querySelector('[type=submit]');
const personas = (n) => (n === 1 ? '1 persona' : `${n} personas`);

function enviarExcel(confirmar) {
    const cuerpo = new FormData();
    cuerpo.append('archivo', formImportar.elements.archivo.files[0]);
    cuerpo.append('confirmar', confirmar ? 1 : 0);
    return api('/trabajadores/importar', 'POST', cuerpo, 90000);
}
function limpiarRevision() {
    revision.replaceChildren();
    errorImportar.textContent = '';
    botonImportar.disabled = true;
    botonImportar.textContent = 'Agregar personas';
}
function grupo(clase, titulo, lineas) {
    const bloque = crear('div', '', `grupo ${clase}`);
    const lista = crear('ul');
    lista.append(...lineas.map((linea) => crear('li', linea)));
    bloque.append(crear('h3', titulo), lista);
    return bloque;
}

document.querySelector('[data-abrir=dialogo-importar]').addEventListener('click', limpiarRevision);
formImportar.elements.archivo.addEventListener('change', async (evento) => {
    limpiarRevision();
    const archivo = evento.target.files[0];
    if (!archivo) return;
    revision.append(crear('p', 'Revisando el Excel…', 'suave'));
    const r = await enviarExcel(false);
    if (formImportar.elements.archivo.files[0] !== archivo) return; // Se eligió otro mientras tanto.
    revision.replaceChildren();
    if (!r.ok) {
        errorImportar.textContent = textoError(r);
        evento.target.value = '';           // Permite elegir el mismo archivo ya corregido.
        return;
    }
    const { nuevas, existentes, errores } = r.datos;
    if (errores.length) {
        revision.append(grupo('malas', `${errores.length === 1 ? '1 fila con error, no se agregará' : `${errores.length} filas con error, no se agregarán`}`,
            errores.map((e) => `Fila ${e.fila}${e.nombre ? `, ${e.nombre}` : ''}: ${e.mensaje}`)));
    }
    if (nuevas.length) revision.append(grupo('', `${personas(nuevas.length)} para agregar`, nuevas));
    if (existentes.length) revision.append(grupo('iguales', `${personas(existentes.length)} ya en el sistema, sin cambios`, existentes));
    botonImportar.disabled = nuevas.length === 0;
    botonImportar.textContent = nuevas.length ? `Agregar ${personas(nuevas.length)}` : 'Nada para agregar';
});
formImportar.addEventListener('submit', async (evento) => {
    evento.preventDefault();
    botonImportar.disabled = true;
    errorImportar.textContent = '';
    const r = await enviarExcel(true);
    if (r.ok) return recargarCon(r.datos.message);
    errorImportar.textContent = r.estado === 0 && !r.sinRespuesta
        ? 'No se pudo leer el archivo o no hay conexión. Si lo cambiaste, elígelo de nuevo.' : textoError(r);
    botonImportar.disabled = false;
});
