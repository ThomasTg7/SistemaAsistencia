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

/** Misma barra que dibuja el servidor (franja.blade.php), para verla mientras se edita. */
function pintarFranja(entrada, salida, extras) {
    const vista = document.getElementById('vista-franja');
    vista.replaceChildren();
    if (!entrada || !salida) return;
    const numero = (texto) => Number(texto.slice(0, 2)) + Number(texto.slice(3)) / 60;
    const inicio = numero(entrada);
    let fin = numero(salida);
    if (fin <= inicio) fin += 24;
    let extra = extras ? numero(extras) : null;
    while (extra !== null && extra <= fin) extra += 24;

    const desde = Math.floor(Math.min(6, inicio));
    const hasta = Math.ceil(Math.max(28, extra ?? fin));
    const x = (h) => (h - desde) / (hasta - desde) * 100;
    const poner = (padre, clase, a, b = null, texto = '') => {
        const parte = crear('span', texto, clase);
        parte.style.left = `${x(a)}%`;
        if (b !== null) parte.style.width = `${x(b) - x(a)}%`;
        padre.append(parte);
    };
    const franja = crear('span', '', 'franja');
    const horas = crear('span', '', 'horas');
    franja.append(crear('span', '', 'riel'));
    poner(franja, extra ? 'tramo sigue' : 'tramo', inicio, fin);
    if (extra) poner(franja, 'tramo extra', fin, extra);
    poner(franja, 'media', 24);
    for (let h = Math.ceil((desde + 1) / 8) * 8; h < hasta - 1; h += 8) {
        poner(horas, '', h, null, h % 24 === 0 ? 'medianoche' : `${String(h % 24).padStart(2, '0')}:00`);
    }
    vista.append(franja, horas);
}

function actualizarVistaPrevia() {
    const { hora_entrada, hora_salida, extras_hasta } = formTurno.elements;
    document.getElementById('vista-previa').textContent = describirTurno(hora_entrada.value, hora_salida.value, extras_hasta.value);
    pintarFranja(hora_entrada.value, hora_salida.value, extras_hasta.value);
}

function abrirTurno(titulo, { activo = null, ...valores }) {
    formTurno.reset();
    formTurno.querySelector('.error').textContent = '';
    formTurno.elements.id.value = '';
    for (const [campo, valor] of Object.entries(valores)) formTurno.elements[campo].value = valor;
    document.getElementById('titulo-turno').textContent = titulo;
    const estado = document.getElementById('estado-turno');
    estado.hidden = activo === null;
    estado.textContent = activo ? 'Desactivar turno' : 'Activar turno';
    estado.dataset.accion = `/turnos/${valores.id}/estado`;
    actualizarVistaPrevia();
    dialogoTurno.showModal();
    dialogoTurno.scrollTop = 0;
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
    const { nuevoTurno, editarTurno, copiar, nombre, accion, confirmar } = boton.dataset;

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
    if (accion && (!confirmar || await preguntar(confirmar, boton.textContent))) {
        boton.disabled = true;
        const r = await api(accion, 'POST', {});
        if (r.ok) return recargarCon(r.datos.message);
        boton.disabled = false;
        // Dentro de un diálogo el aviso general quedaría tapado.
        const error = boton.closest('dialog')?.querySelector('.error');
        if (error) error.textContent = r.datos.message; else avisar(r.datos.message, 'error');
    }
});
