// Pantalla de marcaje.
const NOMBRES = { ingreso: 'Ingreso', salida: 'Salida', horas_extras: 'Extra' };
const visor = document.querySelector('.camara');
const video = document.getElementById('camara');
const resultado = document.getElementById('resultado');
const acciones = document.getElementById('resultado-acciones');

let tipo = 'ingreso';
let ocupado = false;          // Hay un envío en curso o un aviso que exige cerrarlo.
let ultimoQr = null;
let ultimoQrVisto = 0;
let relojResultado;
const formRut = document.getElementById('form-rut');
const campoRut = formRut.elements.rut;
const alternar = document.querySelector('.abrir-rut');
const reintentar = document.getElementById('reintentar-camara');
const verificar = document.getElementById('verificar-marca');
const cerrarResultado = document.getElementById('resultado-cerrar');
const confirmarSalida = document.getElementById('confirmar-salida');
const mandos = document.querySelector('.mandos');
const escritorio = matchMedia('(min-width: 900px)');
let usandoRut = false;
let comprobando = false;
let porConfirmar = null;      // Marca que el servidor pide confirmar antes de guardarla.

// ---- Tipo de marca: queda fijo el último elegido ----
function elegirTipo(nuevo) {
    tipo = nuevo;
    ultimoQr = null;          // Cambiar de tipo permite pasar de nuevo la misma credencial.
    visor.dataset.tipo = nuevo;
    document.getElementById('modo').textContent = NOMBRES[nuevo];
    document.getElementById('marcar-rut').textContent = `Marcar ${NOMBRES[nuevo].toLowerCase()}`;
    document.querySelectorAll('.tipos button').forEach((b) => b.setAttribute('aria-pressed', b.dataset.tipo === nuevo));
    sessionStorage.setItem('tipoMarca', nuevo);
}
document.querySelectorAll('.tipos button').forEach((b) => b.addEventListener('click', () => elegirTipo(b.dataset.tipo)));
elegirTipo(sessionStorage.getItem('tipoMarca') in NOMBRES ? sessionStorage.getItem('tipoMarca') : 'ingreso');

// ---- Sonido: dos tonos agudos si se registró, uno grave si no ----
const sonido = document.getElementById('sonido');
sonido.checked = localStorage.getItem('sonido') !== 'no';
sonido.addEventListener('change', () => localStorage.setItem('sonido', sonido.checked ? 'si' : 'no'));
function conexion() {
    document.getElementById('sin-red').hidden = navigator.onLine;
    document.getElementById('marcar-rut').disabled = !navigator.onLine;
    verificar.disabled = comprobando || !navigator.onLine;
    cerrarResultado.disabled = !verificar.hidden && verificar.disabled;
    confirmarSalida.disabled = !navigator.onLine;
    if (!verificar.hidden && !comprobando) {
        document.getElementById('resultado-mensaje').textContent = navigator.onLine
            ? 'Comprueba la última marca antes de repetirla.'
            : 'Sin conexión. Cuando vuelva la red, pulsa Comprobar antes de repetir la marca.';
    }
}
window.addEventListener('online', conexion);
window.addEventListener('offline', conexion);
conexion();

let audio;
document.addEventListener('pointerdown', () => {
    try { audio ??= new AudioContext(); audio.resume(); } catch { /* Sin sonido también funciona. */ }
});
function sonar(exito) {
    if (!audio || !sonido.checked) return;
    (exito ? [[880, 0], [1320, .12]] : [[196, 0]]).forEach(([tono, espera]) => {
        const oscilador = audio.createOscillator();
        const volumen = audio.createGain();
        oscilador.frequency.value = tono;
        volumen.gain.value = .2;
        oscilador.connect(volumen).connect(audio.destination);
        oscilador.start(audio.currentTime + espera);
        oscilador.stop(audio.currentTime + espera + (exito ? .1 : .4));
    });
}

// ---- Registro ----
function mostrarResultado({ clase, titulo, persona = '', mensaje, fijo = false, sinCierre = false, sesionVencida = false, confirmar = false }) {
    clearTimeout(relojResultado);
    resultado.dataset.clase = clase;
    document.getElementById('resultado-titulo').textContent = titulo;
    document.getElementById('resultado-persona').textContent = persona;
    document.getElementById('resultado-mensaje').textContent = mensaje;
    acciones.hidden = !fijo || sinCierre;
    document.getElementById('resultado-sesion').hidden = !sesionVencida;
    confirmarSalida.hidden = !confirmar;
    cerrarResultado.textContent = confirmar ? 'Cancelar' : 'Entendido';
    resultado.hidden = false;
    mandos.inert = fijo;
    if (fijo) resultado.focus({ preventScroll: true });
    if (clase !== 'espera') sonar(clase === 'exito');
    if (!fijo) relojResultado = setTimeout(() => { resultado.hidden = true; }, 1800);
}

function mostrarPendiente() {
    ocupado = true;
    verificar.hidden = false;
    mostrarResultado({ clase: 'falla', titulo: 'SIN CONFIRMAR', fijo: true,
        mensaje: 'Comprueba la última marca antes de repetirla. Si tienes dudas, revisa el historial.' });
    conexion();
}
function nuevaOperacion() {
    if (window.crypto.randomUUID) return window.crypto.randomUUID();
    // getRandomValues también está disponible sin HTTPS en la red local.
    const bytes = window.crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    return Array.from(bytes, (b, i) => ([4, 6, 8, 10].includes(i) ? '-' : '') + b.toString(16).padStart(2, '0')).join('');
}

async function registrar(rut, origen, confirmada = false) {
    if (ocupado || !navigator.onLine || (origen === 'qr' && usandoRut)) return;
    ocupado = true;
    mandos.inert = true;
    // Con red lenta, mostrar que se está enviando para que nadie se retire antes.
    const espera = setTimeout(() => mostrarResultado({ clase: 'espera', titulo: 'Registrando…', mensaje: 'Espera la confirmación.', fijo: true, sinCierre: true }), 500);
    const operacion = nuevaOperacion();
    sessionStorage.setItem('pendiente', operacion);
    const r = await api('/registro-asistencia', 'POST', { rut, tipo, origen, operacion, confirmada });
    clearTimeout(espera);
    if (!r.estado || r.estado >= 500 || (r.estado < 400 && !r.datos?.success)) return mostrarPendiente();
    sessionStorage.removeItem('pendiente');
    if (r.estado === 422 && r.datos.confirmar) {
        porConfirmar = [rut, origen];
        verificar.hidden = true;
        conexion();
        return mostrarResultado({ clase: 'rechazo', titulo: 'Confirma la salida', persona: r.datos.persona, mensaje: r.datos.message, fijo: true, confirmar: true });
    }
    resolver(r);
}
confirmarSalida.addEventListener('click', () => {
    if (!porConfirmar || !navigator.onLine) return;
    const marca = porConfirmar;
    porConfirmar = null;
    resultado.hidden = true;
    ocupado = false;
    registrar(...marca, true);
});

function resolver(r) {
    ultimoQrVisto = Date.now();
    verificar.hidden = true;
    conexion();
    if (r.ok) {
        formRut.reset();
        const { nombres, apellidos } = r.datos.data;
        mostrarResultado({ clase: 'exito', titulo: 'Registrado', persona: `${nombres} ${apellidos}`, mensaje: r.datos.message });
        agregarUltima(`${nombres} ${apellidos}`, `${NOMBRES[r.datos.data.tipo]} ${r.datos.data.hora}`);
    } else if (r.estado === 422) {
        mostrarResultado({ clase: 'rechazo', titulo: 'No corresponde', mensaje: r.datos.message });
    } else {
        // Sin red, sesión vencida o falla del servidor: queda fijo para que nadie crea que marcó.
        ultimoQr = null;
        return mostrarResultado({
            clase: 'falla', titulo: 'NO REGISTRADO',
            mensaje: r.datos.message, fijo: true, sesionVencida: r.sesionVencida,
        });
    }
    ocupado = false;
}
verificar.addEventListener('click', async () => {
    if (comprobando || !navigator.onLine) return;
    comprobando = true;
    conexion();
    const r = await api('/asistencia/confirmacion/' + sessionStorage.getItem('pendiente'));
    comprobando = false;
    conexion();
    if (!r.ok || !r.datos?.success) {
        if (!navigator.onLine) return;
        document.getElementById('resultado-mensaje').textContent = r.datos.message + ' Revisa el historial antes de repetir.';
        document.getElementById('resultado-sesion').hidden = !r.sesionVencida;
        return;
    }
    sessionStorage.removeItem('pendiente');
    resolver(r);
});
if (sessionStorage.getItem('pendiente')) mostrarPendiente();
cerrarResultado.addEventListener('click', () => {
    if (comprobando || (!verificar.hidden && !navigator.onLine)) return;
    if (!verificar.hidden && !window.confirm('La marca sigue sin confirmar. ¿Ya revisaste el historial?')) return;
    sessionStorage.removeItem('pendiente');
    verificar.hidden = true;
    resultado.hidden = true;
    mandos.inert = false;
    porConfirmar = null;
    ultimoQrVisto = Date.now(); // La credencial puede seguir frente a la cámara.
    ocupado = false;
});

function agregarUltima(nombre, texto) {
    document.getElementById('ultima-nombre').textContent = nombre;
    document.getElementById('ultima-hora').textContent = texto;
    document.getElementById('ultima-movil').hidden = false;
    mandos.scrollTop = 0;
    const lista = document.getElementById('ultimas');
    const fila = crear('li');
    fila.append(crear('span', nombre), crear('span', texto, 'suave'));
    lista.prepend(fila);
    [...lista.children].slice(5).forEach((f) => f.remove());
}

// ---- RUT con teclado en pantalla ----
function actualizarModo() {
    document.body.classList.toggle('con-teclado', usandoRut);
    formRut.hidden = !usandoRut && !escritorio.matches;
    alternar.textContent = usandoRut ? 'Volver al QR' : 'Marcar con RUT';
    alternar.hidden = escritorio.matches && !usandoRut;
    alternar.setAttribute('aria-expanded', String(!formRut.hidden));
}

function cambiarModo(manual) {
    if (ocupado || usandoRut === manual) return;
    usandoRut = manual;
    actualizarModo();
    mandos.scrollTop = 0;
    if (manual) {
        detenerCamara();
        reintentar.hidden = true;
        visor.classList.remove('sin-camara');
        document.getElementById('camara-mensaje').textContent = 'Lector en pausa mientras marcas con RUT.';
    } else {
        formRut.reset();
        abrirCamara();
    }
}
escritorio.addEventListener('change', actualizarModo);
actualizarModo();
alternar.addEventListener('click', () => cambiarModo(!usandoRut));
campoRut.addEventListener('focus', () => cambiarModo(true));
campoRut.addEventListener('input', () => cambiarModo(true));

/** "123456785" se muestra como "12.345.678-5". */
function escribirRut(texto) {
    const limpio = texto.toUpperCase().replace(/[^0-9K]/g, '').slice(0, 9);
    campoRut.value = limpio.length < 2 ? limpio : `${limpio.slice(0, -1).replace(/\B(?=(\d{3})+$)/g, '.')}-${limpio.slice(-1)}`;
}
campoRut.addEventListener('input', () => escribirRut(campoRut.value));
formRut.addEventListener('click', (evento) => {
    const tecla = evento.target.closest('[data-tecla]')?.dataset.tecla;
    if (!tecla) return;
    cambiarModo(true);
    const actual = campoRut.value.replace(/[.-]/g, '');
    escribirRut(tecla === 'borrar' ? actual.slice(0, -1) : actual + tecla);
});
formRut.addEventListener('submit', (evento) => {
    evento.preventDefault();
    const rut = campoRut.value.trim();
    if (rut && usandoRut) registrar(rut, 'rut');
});

// ---- Cámara ----
const lienzo = document.createElement('canvas');
const pincel = lienzo.getContext('2d', { willReadFrequently: true });

function leerQr() {
    if (usandoRut || ocupado || !navigator.onLine || document.hidden || document.querySelector('dialog[open]') ||
        video.readyState < video.HAVE_ENOUGH_DATA || !video.videoWidth) return;
    const escala = Math.min(1, 640 / video.videoWidth);
    lienzo.width = video.videoWidth * escala;
    lienzo.height = video.videoHeight * escala;
    pincel.drawImage(video, 0, 0, lienzo.width, lienzo.height);
    const imagen = pincel.getImageData(0, 0, lienzo.width, lienzo.height);
    const codigo = jsQR(imagen.data, imagen.width, imagen.height)?.data;
    if (!codigo) return;

    // La misma credencial se reenvía solo si dejó de verse por 4 segundos.
    const repetido = codigo === ultimoQr && Date.now() - ultimoQrVisto < 4000;
    ultimoQr = codigo;
    ultimoQrVisto = Date.now();
    if (!repetido) registrar(codigo, 'qr');
}

let intervaloCamara;
let solicitudCamara = 0;
function detenerCamara() {
    solicitudCamara++;
    clearInterval(intervaloCamara);
    video.srcObject?.getTracks().forEach(track => track.stop());
    video.srcObject = null;
}
async function abrirCamara() {
    if (usandoRut || document.hidden) return;
    detenerCamara();
    const solicitud = solicitudCamara;
    const mensaje = document.getElementById('camara-mensaje');
    reintentar.hidden = true;
    visor.classList.remove('sin-camara');
    mensaje.textContent = 'Abriendo cámara…';
    try {
        if (typeof jsQR !== 'function' || !navigator.mediaDevices?.getUserMedia) throw new Error('Sin lector');
        const flujo = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
        // Puede haberse cambiado de modo antes de aceptar el permiso.
        if (solicitud !== solicitudCamara) {
            flujo.getTracks().forEach(track => track.stop());
            return;
        }
        video.srcObject = flujo;
        await video.play();
        if (solicitud !== solicitudCamara) return;
        mensaje.textContent = 'Acerca el QR de la credencial';
        intervaloCamara = setInterval(leerQr, 125);
        flujo.getVideoTracks()[0]?.addEventListener('ended', () => {
            if (solicitud === solicitudCamara) falloCamara('Se interrumpió la cámara.');
        });
    } catch (error) {
        if (solicitud !== solicitudCamara) return;
        falloCamara(typeof jsQR !== 'function' ? 'No se cargó el lector.' :
            error.name === 'NotAllowedError' ? 'Cámara bloqueada. Activa el permiso en tu navegador.' :
            'Cámara no disponible.');
    }
}
function falloCamara(aviso) {
    detenerCamara();
    visor.classList.add('sin-camara');
    reintentar.hidden = false;
    document.getElementById('camara-mensaje').textContent = aviso + ' Puedes marcar con RUT.';
}
reintentar.addEventListener('click', abrirCamara);
document.addEventListener('visibilitychange', () => document.hidden ? detenerCamara() : abrirCamara());
window.addEventListener('pagehide', detenerCamara);
abrirCamara();
