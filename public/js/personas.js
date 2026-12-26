// Lista de personas con filtros inmediatos y ficha al costado (PC) o a pantalla completa (móvil).
const filas = [...document.querySelectorAll('#gente a')];
const buscador = document.getElementById('buscar-persona');
const selectorEmpresa = document.getElementById('empresa-persona');
const selectorActividad = document.getElementById('activo-persona');
const selectorTurno = document.getElementById('turno-persona');
const panelFicha = document.getElementById('ficha');
const botonesEstado = [...document.querySelectorAll('#filtros-persona [data-estado]')];
const enPc = window.matchMedia('(min-width: 900px)');

function aplicarFiltros(cambios = {}, conservarFecha = false) {
    const destino = new URL(location.href);
    const filtros = {
        buscar_rut: buscador.value, empresa_id: selectorEmpresa.value, turno_id: selectorTurno.value,
        activo: selectorActividad.value, estado: botonesEstado.find((b) => b.getAttribute('aria-pressed') === 'true')?.dataset.estado,
        ...cambios,
    };
    for (const [clave, valor] of Object.entries(filtros)) {
        if (valor) destino.searchParams.set(clave, valor);
        else destino.searchParams.delete(clave);
    }
    if (!conservarFecha) destino.searchParams.delete('fecha');
    destino.searchParams.delete('page');
    destino.hash = '';
    location.assign(destino);
}
document.getElementById('buscar-personas').addEventListener('submit', (evento) => {
    evento.preventDefault();
    aplicarFiltros({}, true);
});
selectorEmpresa.addEventListener('change', () => aplicarFiltros({ turno_id: '' }));
selectorTurno.addEventListener('change', () => aplicarFiltros());
selectorActividad.addEventListener('change', () => aplicarFiltros());
botonesEstado.forEach((boton) => boton.addEventListener('click', () => aplicarFiltros({ estado: boton.dataset.estado })));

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
