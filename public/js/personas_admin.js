// Altas, edición, estado, cambios de turno y carga por Excel.
const formPersona = document.getElementById('form-persona');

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
