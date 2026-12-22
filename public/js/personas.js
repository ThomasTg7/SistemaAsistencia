// Lista de personas con filtros inmediatos y ficha al costado (PC) o a pantalla completa (móvil).
const filas = [...document.querySelectorAll('#gente a')];
const buscador = document.getElementById('buscar-persona');
const selectorEmpresa = document.getElementById('empresa-persona');
const panelFicha = document.getElementById('ficha');
const botonesEstado = [...document.querySelectorAll('#filtros-persona [data-estado]')];
const enPc = window.matchMedia('(min-width: 900px)');

const sinTildes = (texto) => texto.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
const soloRut = (texto) => texto.toLowerCase().replace(/[^0-9k]/g, '');

function filtrar() {
    const texto = buscador.value.trim();
    const estado = botonesEstado.find((b) => b.getAttribute('aria-pressed') === 'true').dataset.estado;
    const palabras = sinTildes(texto).split(/[\s,]+/).filter(Boolean);
    const coincide = /\d/.test(texto)
        ? (d) => soloRut(d.rut).includes(soloRut(texto))
        : (d) => palabras.every((p) => sinTildes(d.nombre).includes(p));
    let visibles = 0;
    for (const { dataset, parentElement } of filas) {
        const ver = coincide(dataset) && (!estado || dataset.estado === estado) && (!selectorEmpresa.value || dataset.empresa === selectorEmpresa.value);
        parentElement.hidden = !ver;
        visibles += ver;
    }
    document.getElementById('sin-personas').hidden = visibles > 0;
    document.getElementById('gente').hidden = visibles === 0;
}
buscador.addEventListener('input', filtrar);
selectorEmpresa.addEventListener('change', filtrar);
botonesEstado.forEach((boton) => boton.addEventListener('click', () => {
    botonesEstado.forEach((b) => b.setAttribute('aria-pressed', b === boton));
    filtrar();
}));
filtrar();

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
