// Utilidades comunes de las pantallas nuevas.

/** Llama al servidor. Nunca lanza: siempre devuelve { ok, estado, datos, sesionVencida }.
 * Corta a los 10 segundos; en ese caso agrega sinRespuesta, porque el servidor pudo haber guardado. */
async function api(url, metodo = 'GET', cuerpo = null) {
    let respuesta;
    const control = new AbortController();
    const limite = setTimeout(() => control.abort(), 10000);
    try {
        respuesta = await fetch(url, {
            method: metodo,
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: cuerpo === null ? null : JSON.stringify(cuerpo),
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

let relojAviso;
function avisar(texto, tipo = 'exito') {
    const aviso = document.getElementById('aviso');
    aviso.textContent = texto;
    aviso.dataset.tipo = tipo;
    aviso.hidden = false;
    clearTimeout(relojAviso);
    relojAviso = setTimeout(() => { aviso.hidden = true; }, 4000);
}

/** Muestra un aviso después de recargar la página. */
function recargarCon(texto) {
    sessionStorage.setItem('aviso', texto);
    location.reload();
}
const avisoPendiente = sessionStorage.getItem('aviso');
if (avisoPendiente) {
    sessionStorage.removeItem('aviso');
    avisar(avisoPendiente);
}

/**
 * Envía un formulario dentro de un <dialog>. Los errores se muestran en su .error.
 * preparar(datos) devuelve [url, metodo, cuerpo].
 */
function enviarFormulario(formulario, preparar) {
    formulario.addEventListener('submit', async (evento) => {
        evento.preventDefault();
        const error = formulario.querySelector('.error');
        const boton = formulario.querySelector('[type=submit]');
        error.textContent = '';
        boton.disabled = true;
        const r = await api(...preparar(Object.fromEntries(new FormData(formulario))));
        boton.disabled = false;
        if (r.ok) return recargarCon(r.datos.message);
        error.textContent = r.datos.errors ? Object.values(r.datos.errors).flat().join(' ') : r.datos.message;
    });
}

document.addEventListener('click', (evento) => {
    if (evento.target.closest('[data-cerrar]')) evento.target.closest('dialog').close();
});
