// Lista de personas y ficha al costado (PC) o a pantalla completa (móvil).
const filas = [...document.querySelectorAll('#gente a')];
const filtrosSecundarios = document.getElementById('filtros-secundarios-personas');
const selectorEmpresa = document.getElementById('empresa-persona');
const selectorTurno = document.getElementById('turno-persona');
const empresaInicial = selectorEmpresa.value;
const turnoInicial = selectorTurno.value;
const fechaFiltro = filtrosSecundarios.elements.namedItem('fecha');
const panelFicha = document.getElementById('ficha');
const enPc = window.matchMedia('(min-width: 900px)');

function actualizarTurnos() {
    for (const opcion of selectorTurno.options) {
        const seleccionAnterior = selectorEmpresa.value === empresaInicial && opcion.value === turnoInicial;
        const fueraDeEmpresa = selectorEmpresa.value && opcion.dataset.empresa !== selectorEmpresa.value;
        opcion.hidden = opcion.disabled = Boolean(opcion.value && fueraDeEmpresa && !seleccionAnterior);
    }
    if (selectorTurno.selectedOptions[0]?.disabled) selectorTurno.value = '';
    actualizarFechaFiltro();
}

function actualizarFechaFiltro() {
    if (fechaFiltro) fechaFiltro.disabled = selectorTurno.value !== turnoInicial;
}

selectorEmpresa.addEventListener('change', actualizarTurnos);
selectorTurno.addEventListener('change', actualizarFechaFiltro);
actualizarTurnos();

// La dirección guarda la persona abierta (#persona-12): el botón Atrás del teléfono vuelve a la lista.
let pedido = 0;
let posicionLista = 0;
async function mostrarFicha() {
    const elegida = location.hash.match(/^#persona-(\d+)$/)?.[1];
    // En PC siempre hay una ficha a la vista: la primera de la lista si no se eligió otra.
    const id = elegida ?? (enPc.matches ? filas.find((f) => !f.parentElement.hidden)?.hash.slice(9) : null);
    if (elegida && !document.body.classList.contains('con-ficha')) posicionLista = scrollY;
    document.body.classList.toggle('vuelve', !elegida && document.body.classList.contains('con-ficha'));
    document.body.classList.toggle('con-ficha', Boolean(elegida));
    filas.forEach((f) => (f.hash === `#persona-${id}` ? f.setAttribute('aria-current', 'true') : f.removeAttribute('aria-current')));
    const numero = ++pedido;
    if (!id) {
        panelFicha.replaceChildren();
        window.scrollTo(0, posicionLista);
        return;
    }
    const respuesta = await fetch(`/trabajadores/${id}/ficha`).catch(() => null);
    if (numero !== pedido) return;              // Ya se eligió a otra persona.
    if (respuesta?.redirected) return location.reload(); // La sesión venció.
    if (respuesta?.ok) {
        panelFicha.innerHTML = await respuesta.text();
    } else {
        const volver = crear('a', 'Volver a personas');
        volver.href = '#';
        const mensaje = crear('p', respuesta?.status === 404 ? 'Esta persona ya no existe. ' : 'No se pudo abrir la ficha. Revisa la conexión. ', 'vacio');
        mensaje.append(volver);
        panelFicha.replaceChildren(mensaje);
    }
    panelFicha.scrollTop = 0;
    if (elegida && !enPc.matches) window.scrollTo(0, 0);
}
window.addEventListener('hashchange', mostrarFicha);
enPc.addEventListener('change', mostrarFicha);
mostrarFicha();
