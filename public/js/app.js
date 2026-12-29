// Utilidades comunes de todas las pantallas.

/** Llama al servidor. Nunca lanza: siempre devuelve { ok, estado, datos, sesionVencida }.
 * Un FormData se envía tal cual, para subir archivos.
 * Corta a los 10 segundos, o a los indicados en espera; en ese caso agrega sinRespuesta, porque el servidor pudo haber guardado. */
async function api(url, metodo = 'GET', cuerpo = null, espera = 10000) {
    const conArchivo = cuerpo instanceof FormData;
    let respuesta;
    const control = new AbortController();
    const limite = setTimeout(() => control.abort(), espera);
    try {
        respuesta = await fetch(url, {
            method: metodo,
            headers: {
                'Accept': 'application/json',
                ...(conArchivo ? {} : { 'Content-Type': 'application/json' }),
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: cuerpo === null || conArchivo ? cuerpo : JSON.stringify(cuerpo),
            signal: control.signal,
        });
    } catch {
        if (control.signal.aborted) {
            return {
                ok: false, estado: 0, sesionVencida: false, sinRespuesta: true,
                datos: { message: 'El servidor no respondió. Antes de repetir, revisa si quedó guardado.' },
            };
        }
        return { ok: false, estado: 0, sesionVencida: false, datos: { message: 'Sin conexión con el servidor.' } };
    } finally {
        clearTimeout(limite);
    }
    if (respuesta.status === 401 || respuesta.status === 419) {
        return { ok: false, estado: respuesta.status, sesionVencida: true, datos: { message: 'La sesión venció.' } };
    }
    const datos = await respuesta.json().catch(() => null);
    if (datos === null) {
        return { ok: false, estado: respuesta.status, sesionVencida: false, datos: { message: 'Respuesta inesperada del servidor.' } };
    }
    return { ok: respuesta.ok, estado: respuesta.status, sesionVencida: false, datos };
}

/** Crea un elemento con texto seguro: nunca interpreta HTML. */
function crear(etiqueta, texto = '', clase = '') {
    const elemento = document.createElement(etiqueta);
    elemento.textContent = texto;
    if (clase) elemento.className = clase;
    return elemento;
}

// Al salir de un campo de RUT completo se muestra como se guardará: "123456785" pasa a "12.345.678-5".
document.addEventListener('change', ({ target }) => {
    if (!target.matches('[data-formato-rut]')) return;
    const partes = target.value.toUpperCase().replace(/[.\s]/g, '').replace(/\p{Pd}/gu, '-').match(/^0*([1-9]\d?)(\d{3})(\d{3})-?([\dK])$/);
    if (partes) target.value = `${partes[1]}.${partes[2]}.${partes[3]}-${partes[4]}`;
});

let relojAviso;
function avisar(texto, tipo = 'exito') {
    const aviso = document.getElementById('aviso');
    aviso.textContent = texto;
    aviso.dataset.tipo = tipo;
    aviso.classList.add('visible');
    clearTimeout(relojAviso);
    relojAviso = setTimeout(() => aviso.classList.remove('visible'), 4000);
}
document.getElementById('aviso').addEventListener('click', (evento) => evento.currentTarget.classList.remove('visible'));

/** Aplica un cambio grande de pantalla con el mismo fundido que hay entre secciones. */
function conTransicion(cambio) {
    if (document.startViewTransition && !matchMedia('(prefers-reduced-motion: reduce)').matches) document.startViewTransition(cambio);
    else cambio();
}

/** Muestra un aviso después de recargar la página. */
function recargarCon(texto) {
    sessionStorage.setItem('aviso', texto);
    location.reload();
}
const avisoPendiente = sessionStorage.getItem('aviso');
if (avisoPendiente) {
    sessionStorage.removeItem('aviso');
    requestAnimationFrame(() => requestAnimationFrame(() => avisar(avisoPendiente))); // Para que se vea bajar.
}

/** Errores de validación juntos, o el mensaje general. */
function textoError(r) {
    return r.datos.errors ? Object.values(r.datos.errors).flat().join(' ') : r.datos.message;
}

/** Escribe el error y lo deja a la vista: en el teléfono puede quedar bajo los botones. */
function mostrarError(elemento, texto) {
    elemento.textContent = texto;
    elemento.scrollIntoView({ block: 'center' });
}

/** Vacía el formulario de un diálogo y lo abre. */
function abrirDialogo(id) {
    const dialogo = document.getElementById(id);
    dialogo.querySelector('form')?.reset();
    dialogo.querySelectorAll('.error').forEach((e) => { e.textContent = ''; });
    dialogo.showModal();
    dialogo.scrollTop = 0;
    return dialogo;
}

/** Pide confirmación en un diálogo propio. Responde true solo si se toca el botón de la acción. */
function preguntar(texto, accion) {
    const dialogo = crear('dialog');
    const botones = crear('div', '', 'guardar');
    const si = crear('button', accion, 'b peligro');
    const no = crear('button', 'Cancelar', 'b claro');
    si.type = no.type = 'button';
    no.dataset.cerrar = '';
    si.addEventListener('click', () => dialogo.close('si'));
    botones.append(si, no);
    dialogo.setAttribute('aria-label', accion);
    const mensaje = crear('p', texto);
    mensaje.style.marginBottom = '18px';
    dialogo.append(mensaje, botones);
    document.body.append(dialogo);
    dialogo.showModal();
    return new Promise((resolver) => dialogo.addEventListener('close', () => {
        resolver(dialogo.returnValue === 'si');
        setTimeout(() => dialogo.remove(), 500); // Después de la animación de salida.
    }));
}

/**
 * Envía un formulario dentro de un <dialog>. Los errores se muestran en su .error.
 * preparar(datos) devuelve [url, metodo, cuerpo]. alGuardar(datos) corre antes de recargar.
 */
function enviarFormulario(formulario, preparar, alGuardar = () => {}) {
    formulario.addEventListener('submit', async (evento) => {
        evento.preventDefault();
        const error = formulario.querySelector('.error');
        const boton = formulario.querySelector('[type=submit]');
        error.textContent = '';
        boton.disabled = true;
        const r = await api(...preparar(Object.fromEntries(new FormData(formulario))));
        boton.disabled = false;
        if (r.ok) {
            alGuardar(r.datos);
            return recargarCon(r.datos.message);
        }
        mostrarError(error, textoError(r));
    });
}

document.addEventListener('click', (evento) => {
    if (evento.target.closest('[data-cerrar]')) evento.target.closest('dialog').close();
    // Tocar el fondo oscuro también cierra.
    if (evento.target.matches('dialog')) {
        const c = evento.target.getBoundingClientRect();
        if (evento.clientX < c.left || evento.clientX > c.right || evento.clientY < c.top || evento.clientY > c.bottom) evento.target.close();
    }
    const abrir = evento.target.closest('[data-abrir]');
    if (abrir) abrirDialogo(abrir.dataset.abrir);
    const hora = evento.target.closest('[data-usar-hora]');
    if (hora) hora.closest('.hora-envio').querySelector('input').value = hora.dataset.usarHora;
});

// Preguntas que la página trae listas, como la que sigue a confirmar el correo.
document.querySelectorAll('dialog[data-abrir-al-cargar]').forEach((dialogo) => dialogo.showModal());
