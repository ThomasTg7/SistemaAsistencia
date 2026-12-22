// Lista de quienes faltan por marcar.
const formFaltantes = document.getElementById('form-faltantes');
formFaltantes.addEventListener('submit', async (evento) => {
    evento.preventDefault();
    const resumen = document.getElementById('faltantes-resumen');
    const lista = document.getElementById('faltantes-lista');
    lista.replaceChildren();
    resumen.textContent = 'Buscando…';

    const r = await api(`/asistencia/faltantes?${new URLSearchParams(new FormData(formFaltantes))}`);
    if (!r.ok) {
        resumen.textContent = r.datos.message;
        return;
    }
    const { fecha, total, trabajadores } = r.datos;
    const dia = new Date(`${fecha}T12:00`).toLocaleDateString('es-CL', { weekday: 'long', day: 'numeric', month: 'long' });
    resumen.textContent = total === 0
        ? `Este turno no tiene personas asignadas el ${dia}.`
        : trabajadores.length === 0 ? `No falta nadie. Turno del ${dia}.` : `Faltan ${trabajadores.length} de ${total}. Turno del ${dia}.`;
    lista.append(...trabajadores.map((t) => {
        const fila = crear('li');
        fila.append(crear('span', `${t.apellidos}, ${t.nombres}`), crear('span', t.rut, 'suave'));
        return fila;
    }));
});
