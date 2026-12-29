// Altas, edición, estado, cambios de turno y carga por Excel.
const formPersona = document.getElementById('form-persona');
const formImportar = document.getElementById('form-importar');

// ---- Agregar y editar ----
function ajustarTurnos() {
    const { empresa_id: empresa, turno_id: turno } = formPersona.elements;
    for (const opcion of turno.options) opcion.hidden = opcion.disabled = Boolean(opcion.value) && opcion.dataset.empresa !== empresa.value;
    if (turno.selectedOptions[0]?.disabled) turno.value = '';
}

panelFicha.addEventListener('change', (evento) => {
    const empresa = evento.target;
    const formulario = empresa.closest('[data-trasladar-persona]');
    if (!formulario || empresa.name !== 'empresa_id') return;
    const turno = formulario.elements.turno_id;
    for (const opcion of turno.options) opcion.hidden = opcion.disabled = Boolean(opcion.value) && opcion.dataset.empresa !== empresa.value;
    turno.value = '';
    const confirmar = formulario.querySelector('[data-confirmar-cambios]');
    confirmar.hidden = confirmar.querySelector('input').disabled = true;
    confirmar.querySelector('input').checked = false;
    formulario.querySelector('.error').textContent = '';
    formulario.querySelector('[data-resolver]').hidden = true;
});
function ajustarBanco() {
    const otro = document.getElementById('campo-otro-banco');
    if (!otro) return;
    otro.hidden = formPersona.elements.banco.value !== 'Otro';
    otro.querySelector('input').required = !otro.hidden;
}

function abrirPersona(persona = null, ingresoCerrado = false) {
    abrirDialogo('dialogo-persona');
    const campos = formPersona.elements;
    campos.id.value = '';
    document.getElementById('titulo-persona').textContent = persona ? 'Editar datos' : 'Agregar persona';
    campos.rut.readOnly = Boolean(persona);
    campos.fecha_ingreso.readOnly = ingresoCerrado;
    for (const dato of formPersona.querySelectorAll('[data-dato-asignacion]')) {
        dato.hidden = Boolean(persona);
        dato.querySelector('select').disabled = dato.hidden;
    }
    for (const opcion of campos.empresa_id.options) {
        opcion.hidden = opcion.disabled = 'desactivada' in opcion.dataset && opcion.value !== String(persona?.empresa_id);
    }
    for (const [campo, valor] of Object.entries(persona ?? {})) {
        if (campos[campo]) campos[campo].value = valor ?? '';
    }
    if (persona?.banco && campos.banco.value !== persona.banco) {
        campos.banco.value = 'Otro';
        campos.banco_otro.value = persona.banco;
    }
    const privados = formPersona.querySelector('details');
    if (privados) privados.open = false;
    ajustarTurnos();
    ajustarBanco();
}
if (formPersona) {
    formPersona.elements.empresa_id.addEventListener('change', ajustarTurnos);
    formPersona.elements.banco?.addEventListener('change', ajustarBanco);
    document.getElementById('agregar-persona')?.addEventListener('click', () => abrirPersona());

    enviarFormulario(formPersona, ({ id, ...datos }) => (id
        ? ['/trabajadores/update', 'PUT', { id, ...datos }]
        : ['/trabajadores', 'POST', datos]),
    ({ trabajador }) => { if (trabajador) history.replaceState(null, '', `#persona-${trabajador.id}`); });
}

// ---- Ficha: editar y cambiar turno por un día ----
panelFicha.addEventListener('click', async (evento) => {
    const boton = evento.target.closest('button');
    if (boton?.dataset.editarPersona) abrirPersona(JSON.parse(boton.dataset.editarPersona), 'ingresoCerrado' in boton.dataset);
    if (boton?.dataset.quitarCambio) {
        boton.disabled = true;
        const r = await api(boton.dataset.quitarCambio, 'DELETE');
        avisar(r.datos.message, r.ok ? 'exito' : 'error');
        if (r.ok) mostrarFicha(); else boton.disabled = false;
    }
});
panelFicha.addEventListener('submit', async (evento) => {
    const formulario = evento.target;
    const { cambioTurno, estadoPersona, turnoHabitual, trasladarPersona } = formulario.dataset;
    if (!cambioTurno && !estadoPersona && !turnoHabitual && !trasladarPersona) return;
    evento.preventDefault();
    const boton = formulario.querySelector('[type=submit]');
    boton.disabled = true;
    const r = await api(cambioTurno ?? estadoPersona ?? turnoHabitual ?? trasladarPersona,
        turnoHabitual || trasladarPersona ? 'PUT' : 'POST', Object.fromEntries(new FormData(formulario)));
    boton.disabled = false;
    if (!r.ok) {
        mostrarError(formulario.querySelector('.error'), textoError(r));
        const resolver = formulario.querySelector('[data-resolver]');
        if (resolver && r.datos.url_resolver) {
            resolver.href = r.datos.url_resolver;
            resolver.hidden = false;
        }
        if (estadoPersona && 'cambios_futuros' in r.datos) {
            avisar(r.datos.message, 'error');
            mostrarFicha();
        }
        if (trasladarPersona && 'cambios_futuros' in r.datos) {
            const confirmar = formulario.querySelector('[data-confirmar-cambios]');
            const entrada = confirmar.querySelector('input');
            const requiereConfirmar = r.datos.cambios_futuros > 0;
            confirmar.hidden = entrada.disabled = !requiereConfirmar;
            entrada.required = requiereConfirmar;
            entrada.checked = false;
            entrada.value = r.datos.cambios_futuros;
            confirmar.querySelector('b').textContent = entrada.value;
        }
        return;
    }
    if (estadoPersona || turnoHabitual || trasladarPersona) return recargarCon(r.datos.message);
    avisar(r.datos.message);
    mostrarFicha();
});

// ---- Carga por Excel: al elegir el archivo se revisa; solo se guarda al confirmar ----
const revision = document.getElementById('revision');
const errorImportar = formImportar?.querySelector('.error');
const botonImportar = formImportar?.querySelector('.guardar [type=submit]');
const botonReactivar = document.getElementById('reactivar-excel');
const personas = (n) => (n === 1 ? '1 persona' : `${n} personas`);

function enviarExcel(confirmar, reactivar = false) {
    const cuerpo = new FormData();
    cuerpo.append('archivo', formImportar.elements.archivo.files[0]);
    cuerpo.append('reactivar', reactivar ? 1 : 0);
    cuerpo.append('confirmar', confirmar ? 1 : 0);
    return api('/trabajadores/importar', 'POST', cuerpo, 90000);
}
function limpiarRevision() {
    if (botonReactivar) botonReactivar.hidden = true;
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

document.querySelector('[data-abrir=dialogo-importar]')?.addEventListener('click', limpiarRevision);
formImportar?.elements.archivo.addEventListener('change', async (evento) => {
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
    const { nuevas, existentes, inactivas, errores } = r.datos;
    if (inactivas.length) {
        revision.append(grupo('iguales', 'Inactivas. Se conserva la ficha y solo se agrega el reingreso.', inactivas));
        if (botonReactivar) botonReactivar.hidden = false;
    }
    if (errores.length) {
        revision.append(grupo('malas', `${errores.length === 1 ? '1 fila con error, no se agregará' : `${errores.length} filas con error, no se agregarán`}`,
            errores.map((e) => `Fila ${e.fila}${e.nombre ? `, ${e.nombre}` : ''}: ${e.mensaje}`)));
    }
    if (nuevas.length) revision.append(grupo('', `${personas(nuevas.length)} para agregar`, nuevas));
    if (existentes.length) revision.append(grupo('iguales', `${personas(existentes.length)} ya en el sistema, sin cambios`, existentes));
    botonImportar.disabled = nuevas.length === 0;
    botonImportar.textContent = nuevas.length ? `Agregar ${personas(nuevas.length)}` : 'Nada para agregar';
});
formImportar?.addEventListener('submit', async (evento) => {
    evento.preventDefault();
    const reactivar = evento.submitter === botonReactivar && botonReactivar !== null;
    if (reactivar ? botonReactivar.hidden || botonReactivar.disabled : botonImportar.disabled) return;
    const sinAltas = botonImportar.disabled;
    botonImportar.disabled = true;
    errorImportar.textContent = '';
    if (botonReactivar) botonReactivar.disabled = true;
    const r = await enviarExcel(true, reactivar);
    if (botonReactivar) botonReactivar.disabled = false;
    if (r.ok) return recargarCon(r.datos.message);
    errorImportar.textContent = r.estado === 0 && !r.sinRespuesta
        ? 'No se pudo leer el archivo o no hay conexión. Si lo cambiaste, elígelo de nuevo.' : textoError(r);
    botonImportar.disabled = sinAltas;
});
