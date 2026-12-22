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
let audio;
document.addEventListener('pointerdown', () => {
    try { audio ??= new AudioContext(); audio.resume(); } catch { /* Sin sonido también funciona. */ }
});
function sonar(exito) {
    if (!audio) return;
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

async function registrar(rut, origen) {
    if (ocupado) return;
    ocupado = true;
    // Con red lenta, mostrar que se está enviando para que nadie se retire antes.
    const espera = setTimeout(() => mostrarResultado({ clase: 'espera', titulo: 'Registrando…', mensaje: 'Espera la confirmación.', fijo: true, sinCierre: true }), 500);
    const r = await api('/registro-asistencia', 'POST', { rut, tipo, origen });
    clearTimeout(espera);
    ultimoQrVisto = Date.now();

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
            clase: 'falla', titulo: r.sinRespuesta ? 'SIN CONFIRMAR' : 'NO REGISTRADO',
            mensaje: r.sinRespuesta ? 'El servidor no respondió. Vuelve a marcar.' : r.datos.message, fijo: true, sesionVencida: r.sesionVencida,
        });
    }
    ocupado = false;
}
document.getElementById('resultado-cerrar').addEventListener('click', () => {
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
    if (ocupado || video.readyState < video.HAVE_ENOUGH_DATA) return;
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
    } catch {
        mensaje.textContent = 'No se pudo abrir la cámara. Puedes marcar con RUT.';
    }
}
abrirCamara();
