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
const conexion = () => { document.getElementById('sin-red').hidden = navigator.onLine; };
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
function mostrarResultado({ clase, titulo, persona = '', mensaje, fijo = false, sinCierre = false, sesionVencida = false }) {
    clearTimeout(relojResultado);
    resultado.dataset.clase = clase;
    document.getElementById('resultado-titulo').textContent = titulo;
    document.getElementById('resultado-persona').textContent = persona;
    document.getElementById('resultado-mensaje').textContent = mensaje;
    acciones.hidden = !fijo || sinCierre;
    document.getElementById('resultado-sesion').hidden = !sesionVencida;
    resultado.hidden = false;
    if (clase !== 'espera') sonar(clase === 'exito');
    if (!fijo) relojResultado = setTimeout(() => { resultado.hidden = true; }, 2500);
}

const verificar = document.getElementById('verificar-marca');
function mostrarPendiente() {
    ocupado = true;
    verificar.hidden = false;
    mostrarResultado({ clase: 'falla', titulo: 'SIN CONFIRMAR', fijo: true,
        mensaje: 'Comprueba la última marca antes de repetirla. Si tienes dudas, revisa el historial.' });
}
function nuevaOperacion() {
    if (window.crypto.randomUUID) return window.crypto.randomUUID();
    // getRandomValues también está disponible sin HTTPS en la red local.
    const bytes = window.crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    return Array.from(bytes, (b, i) => ([4, 6, 8, 10].includes(i) ? '-' : '') + b.toString(16).padStart(2, '0')).join('');
}

async function registrar(rut, origen) {
    if (ocupado) return;
    ocupado = true;
    // Con red lenta, mostrar que se está enviando para que nadie se retire antes.
    const espera = setTimeout(() => mostrarResultado({ clase: 'espera', titulo: 'Registrando…', mensaje: 'Espera la confirmación.', fijo: true, sinCierre: true }), 500);
    const operacion = nuevaOperacion();
    sessionStorage.setItem('pendiente', operacion);
    const r = await api('/registro-asistencia', 'POST', { rut, tipo, origen, operacion });
    clearTimeout(espera);
    if (!r.estado || r.estado >= 500 || (r.estado < 400 && !r.datos?.success)) return mostrarPendiente();
    sessionStorage.removeItem('pendiente');
    resolver(r);
}

function resolver(r) {
    ultimoQrVisto = Date.now();
    verificar.hidden = true;
    if (r.ok) {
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
    verificar.disabled = true;
    const r = await api('/asistencia/confirmacion/' + sessionStorage.getItem('pendiente'));
    verificar.disabled = false;
    if (!r.ok) {
        document.getElementById('resultado-mensaje').textContent = r.datos.message + ' Revisa el historial antes de repetir.';
        document.getElementById('resultado-sesion').hidden = !r.sesionVencida;
        return;
    }
    sessionStorage.removeItem('pendiente');
    resolver(r);
});
if (sessionStorage.getItem('pendiente')) mostrarPendiente();
document.getElementById('resultado-cerrar').addEventListener('click', () => {
    if (verificar.disabled) return;
    if (!verificar.hidden && !window.confirm('La marca sigue sin confirmar. ¿Ya revisaste el historial?')) return;
    sessionStorage.removeItem('pendiente');
    verificar.hidden = true;
    resultado.hidden = true;
    ocupado = false;
});

function agregarUltima(nombre, texto) {
    const lista = document.getElementById('ultimas');
    const fila = crear('li');
    fila.append(crear('span', nombre), crear('span', texto, 'suave'));
    lista.prepend(fila);
    [...lista.children].slice(5).forEach((f) => f.remove());
}

// ---- RUT con teclado en pantalla ----
const formRut = document.getElementById('form-rut');
const campoRut = formRut.elements.rut;

/** "123456785" se muestra como "12.345.678-5". */
function escribirRut(texto) {
    const limpio = texto.toUpperCase().replace(/[^0-9K]/g, '').slice(0, 9);
    campoRut.value = limpio.length < 2 ? limpio : `${limpio.slice(0, -1).replace(/\B(?=(\d{3})+$)/g, '.')}-${limpio.slice(-1)}`;
}
campoRut.addEventListener('input', () => escribirRut(campoRut.value));
formRut.addEventListener('click', (evento) => {
    const tecla = evento.target.closest('[data-tecla]')?.dataset.tecla;
    if (!tecla) return;
    const actual = campoRut.value.replace(/[.-]/g, '');
    escribirRut(tecla === 'borrar' ? actual.slice(0, -1) : actual + tecla);
});
document.querySelector('.abrir-rut').addEventListener('click', () => conTransicion(() => {
    formRut.hidden = false;
    document.body.classList.add('con-teclado');
}));

formRut.addEventListener('submit', async (evento) => {
    evento.preventDefault();
    const rut = campoRut.value.trim();
    if (!rut || ocupado) return;
    await registrar(rut, 'rut');
    if (resultado.dataset.clase === 'exito') formRut.reset();
});

// ---- Cámara ----
const lienzo = document.createElement('canvas');
const pincel = lienzo.getContext('2d', { willReadFrequently: true });

function leerQr() {
    if (!navigator.onLine || ocupado || video.readyState < video.HAVE_ENOUGH_DATA) return;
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

async function abrirCamara() {
    const mensaje = document.getElementById('camara-mensaje');
    try {
        if (typeof jsQR === 'undefined') throw new Error('Lector no disponible');
        video.srcObject = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
        mensaje.textContent = 'Acerca el QR de la credencial';
        setInterval(leerQr, 125);
    } catch (error) {
        mensaje.textContent = (typeof jsQR === 'undefined' ? 'No se cargó el lector.' :
            error.name === 'NotAllowedError' ? 'Permite la cámara en el navegador.' :
            'No se pudo abrir la cámara.') + ' Puedes marcar con RUT.';
    }
}
abrirCamara();
