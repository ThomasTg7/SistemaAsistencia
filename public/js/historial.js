const formFiltrosHistorial = document.getElementById('form-filtros-historial');
const temporadaHistorial = formFiltrosHistorial.elements.namedItem('temporada');

if (temporadaHistorial) {
    const { desde, hasta } = formFiltrosHistorial.elements;
    temporadaHistorial.addEventListener('change', () => {
        const temporada = temporadaHistorial.selectedOptions[0];
        if (!temporada.value) return;
        desde.value = temporada.dataset.desde;
        hasta.value = temporada.dataset.hasta;
    });
    for (const fecha of [desde, hasta]) {
        fecha.addEventListener('input', () => { temporadaHistorial.value = ''; });
    }
}

// Correcciones del historial (administrador).
const formCorregir = document.getElementById('form-corregir');

if (formCorregir) {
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
    abrirDialogo('dialogo-corregir');
    for (const [campo, valor] of Object.entries(valores)) formCorregir.elements[campo].value = valor;
    document.getElementById('corregir-quien').textContent = `${persona}. Turno del ${dia}.`;
    document.getElementById('campo-extra').hidden = !tieneExtras;
    alternarAnular();
});

enviarFormulario(formCorregir, ({ id, anular, ingreso, salida, extra, motivo, password }) => anular
    ? [`/jornadas/${id}/anular`, 'POST', { motivo, password }]
    : [`/jornadas/${id}`, 'PUT', { ingreso, salida: salida || null, extra: extra || null, motivo, password }]);


}
// Excel: rangos rápidos en hora de este equipo. Al enviar se cierra, porque la descarga no cambia de página.
const formExcel = document.getElementById('form-excel');
const comoFecha = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const RANGOS = {
    hoy: (h) => [h, h],
    semana: (h) => [new Date(h.getFullYear(), h.getMonth(), h.getDate() - (h.getDay() + 6) % 7), h],
    mes: (h) => [new Date(h.getFullYear(), h.getMonth(), 1), h],
    'mes-pasado': (h) => [new Date(h.getFullYear(), h.getMonth() - 1, 1), new Date(h.getFullYear(), h.getMonth(), 0)],
    todo: () => [null, null],
};
function marcarRango(elegido) {
    formExcel.querySelectorAll('[data-rango]').forEach((b) => b.setAttribute('aria-pressed', b === elegido));
}
formExcel?.addEventListener('click', (evento) => {
    const boton = evento.target.closest('[data-rango]');
    if (!boton) return;
    const [desde, hasta] = RANGOS[boton.dataset.rango](new Date());
    formExcel.elements.desde.value = desde ? comoFecha(desde) : '';
    formExcel.elements.hasta.value = hasta ? comoFecha(hasta) : '';
    marcarRango(boton);
});
formExcel?.addEventListener('input', () => marcarRango(null));
formExcel?.addEventListener('submit', () => formExcel.closest('dialog').close());

// Envío por correo: si no es el correo del envío diario, pregunta si también se usará cada día.
const formCorreo = document.getElementById('form-correo');
if (formCorreo) {
    const pregunta = document.getElementById('correo-diario');
    const detalle = document.getElementById('correo-diario-detalle');
    const preguntar = () => {
        const { destino, diario, current_password: clave } = formCorreo.elements;
        formCorreo.querySelector('[type=submit]').disabled = false; // Al volver atrás puede seguir desactivado.
        pregunta.hidden = pregunta.disabled = destino.value.trim().toLowerCase() === formCorreo.dataset.diario.toLowerCase();
        const usarSiempre = !pregunta.disabled && diario.value === '1';
        detalle.hidden = !usarSiempre;
        clave.disabled = !usarSiempre;
        clave.required = usarSiempre;
    };
    formCorreo.addEventListener('input', preguntar);
    formCorreo.addEventListener('reset', () => setTimeout(preguntar)); // Al abrir, después de vaciarse.
    formCorreo.addEventListener('submit', () => { formCorreo.querySelector('[type=submit]').disabled = true; });
    preguntar();
}
