const formLote = document.getElementById('form-lote-personas');
const casillasLote = [...document.querySelectorAll('[name=lote_persona]')];
const seleccionarLote = document.getElementById('lote-seleccionar');
const marcarPaginaLote = document.getElementById('lote-marcar-pagina');
const abrirLote = document.getElementById('lote-acciones');
const revisarLote = formLote.querySelector('[type=submit]');
const confirmarLote = document.getElementById('lote-confirmar');
const resumenLote = document.getElementById('vista-previa-lote');
const errorLote = formLote.querySelector('.error');
let tokenLote = null;
let revisionLote = 0;

function contarLote() {
    const marcadas = casillasLote.filter((casilla) => casilla.checked).length;
    marcarPaginaLote.checked = marcadas === casillasLote.length;
    marcarPaginaLote.indeterminate = marcadas > 0 && marcadas < casillasLote.length;
    document.getElementById('lote-conteo').textContent = marcadas ? `${marcadas} marcadas de esta página` : '';
    document.getElementById('lote-cantidad-marcada').textContent = `${marcadas} personas marcadas de esta página`;
    return marcadas;
}

seleccionarLote.addEventListener('click', () => {
    const seleccionar = seleccionarLote.getAttribute('aria-pressed') !== 'true';
    seleccionarLote.setAttribute('aria-pressed', seleccionar);
    marcarPaginaLote.closest('label').hidden = abrirLote.hidden = !seleccionar;
    for (const casilla of casillasLote) {
        casilla.closest('label').hidden = !seleccionar;
        if (!seleccionar) casilla.checked = false;
    }
    contarLote();
});
marcarPaginaLote.addEventListener('change', () => {
    for (const casilla of casillasLote) casilla.checked = marcarPaginaLote.checked;
    contarLote();
});
for (const casilla of casillasLote) casilla.addEventListener('change', contarLote);

function invalidarLote() {
    revisionLote++;
    tokenLote = null;
    confirmarLote.hidden = true;
    resumenLote.replaceChildren();
    errorLote.textContent = '';
}

function prepararCamposLote() {
    const { accion, turno_id: turno, empresa_id: empresa, fecha, fecha_ingreso: ingreso } = formLote.elements;
    const traslado = accion.value === 'trasladar';
    const programado = accion.value === 'turno_fecha';
    const exigir = [
        [empresa, traslado], [turno, traslado || programado || accion.value === 'turno_habitual'],
        [fecha, programado], [ingreso, accion.value === 'reactivar'],
    ];
    for (const [campo, visible] of exigir) {
        campo.disabled = campo.closest('label').hidden = !visible;
        campo.required = visible;
    }
    for (const opcion of turno.options) {
        opcion.hidden = opcion.disabled = Boolean(opcion.value) && traslado && opcion.dataset.empresa !== empresa.value;
    }
    if (turno.selectedOptions[0]?.disabled) turno.value = '';
}

abrirLote.addEventListener('click', () => {
    // El manejador de diálogos restablece el formulario al abrirlo.
    queueMicrotask(() => {
        invalidarLote();
        const marcadas = contarLote();
        formLote.elements.seleccion[0].disabled = marcadas === 0;
        formLote.elements.seleccion.value = marcadas ? 'marcados' : 'todos';
        prepararCamposLote();
    });
});
formLote.addEventListener('change', () => {
    invalidarLote();
    prepararCamposLote();
});

function pintarConflictosLote(conflictos) {
    if (!conflictos?.length) return;
    const lista = crear('ul');
    for (const { nombre, mensaje, url_resolver } of conflictos) {
        const fila = crear('li', `${nombre}. ${mensaje} `);
        if (url_resolver) {
            const resolver = crear('a', 'Resolver jornadas');
            resolver.href = url_resolver;
            fila.append(resolver);
        }
        lista.append(fila);
    }
    resumenLote.append(lista);
}

formLote.addEventListener('submit', async (evento) => {
    evento.preventDefault();
    invalidarLote();
    const revision = revisionLote;
    const { _token, ...datos } = Object.fromEntries(new FormData(formLote));
    datos.ids = casillasLote.filter((casilla) => casilla.checked).map((casilla) => casilla.value);
    datos.filtros = JSON.parse(formLote.dataset.filtros);
    revisarLote.disabled = true;
    const r = await api(formLote.dataset.vista, 'POST', datos);
    revisarLote.disabled = false;
    if (!formLote.closest('dialog').open || revision !== revisionLote) return;
    if (!r.ok) {
        mostrarError(errorLote, textoError(r));
        return;
    }
    const { accion, cantidad, cambios_futuros: cambios, conflictos, confirmacion } = r.datos;
    resumenLote.append(crear('p', `${accion} · ${cantidad} ${cantidad === 1 ? 'persona' : 'personas'}`));
    if (r.datos.personas_sin_salida) {
        resumenLote.append(crear('p', `Personas con jornadas sin salida registrada: ${r.datos.personas_sin_salida}. Puedes confirmar la baja sin modificar esas jornadas.`, 'suave'));
    }
    if (cambios) {
        const efecto = {
            baja: 'se conservarán',
            trasladar: 'se cancelarán por ser incompatibles con el destino',
            turno_fecha: 'se reemplazarán',
        }[datos.accion];
        if (efecto) resumenLote.append(crear('p', `Cambios de turno ya programados: ${cambios}. Al confirmar, ${efecto}.`));
    }
    pintarConflictosLote(conflictos);
    tokenLote = confirmacion;
    confirmarLote.hidden = !tokenLote;
    confirmarLote.textContent = ['imprimir', 'descargar'].includes(datos.accion) ? accion : 'Confirmar lote';
});

confirmarLote.addEventListener('click', async () => {
    if (!tokenLote) return;
    const confirmacion = tokenLote;
    const accion = formLote.elements.accion.value;
    const destino = formLote.dataset.confirmar;
    invalidarLote();
    if (['imprimir', 'descargar'].includes(accion)) {
        const exportar = document.createElement('form');
        exportar.method = 'post';
        exportar.action = destino;
        exportar.target = '_blank';
        for (const [nombre, valor] of Object.entries({ _token: formLote.elements._token.value, confirmacion })) {
            const entrada = document.createElement('input');
            entrada.type = 'hidden';
            entrada.name = nombre;
            entrada.value = valor;
            exportar.append(entrada);
        }
        document.body.append(exportar);
        exportar.submit();
        exportar.remove();
        formLote.closest('dialog').close();
        return;
    }
    revisarLote.disabled = true;
    const r = await api(destino, 'POST', { confirmacion });
    revisarLote.disabled = false;
    if (r.ok) return recargarCon(r.datos.message);
    mostrarError(errorLote, textoError(r));
    pintarConflictosLote(r.datos.conflictos);
});
