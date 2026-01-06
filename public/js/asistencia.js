// public/js/asistencia.js

document.addEventListener('DOMContentLoaded', function() {
    // Variables globales
    const video = document.getElementById('camera-preview');
    const overlay = document.getElementById('overlay');
    const btnIngreso = document.getElementById('btn-ingreso');
    const btnSalida = document.getElementById('btn-salida');
    const btnHorasExtras = document.getElementById('btn-horas-extras');
    const inputRut = document.getElementById('input-rut');
    const btnSubmitRut = document.getElementById('btn-submit-rut');
    const errorModal = document.getElementById('errorModal');
    const errorMessage = document.getElementById('errorMessage');
    const modalTitle = document.getElementById('modalTitle'); // Se obtiene el título del modal
    const btnAceptarError = document.getElementById('btnAceptarError');

    let tipoRegistroActual = 'ingreso';
    let escaneoActivo = false;
    let stream = null;
    let ultimoQREscaneado = null;
    let tiempoUltimoEscaneo = 0;

    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    // ============================
    // Iniciar cámara
    // ============================
    async function iniciarCamara() {
        try {
            stream = await navigator.mediaDevices.getUserMedia({ 
                video: { facingMode: 'environment' } 
            });
            video.srcObject = stream;
            video.play();
            escanearQR();
        } catch (error) {
            console.error('Error al acceder a la cámara:', error);
            mostrarMensaje('No se pudo acceder a la cámara. Usa el ingreso manual.', 'error');
        }
    }

    // ============================
    // Escanear código QR
    // ============================
    function escanearQR() {
        if (!escaneoActivo) {
            requestAnimationFrame(escanearQR);
            return;
        }

        const canvas = document.createElement('canvas');
        const context = canvas.getContext('2d');

        if (video.readyState === video.HAVE_ENOUGH_DATA) {
            canvas.height = video.videoHeight;
            canvas.width = video.videoWidth;
            context.drawImage(video, 0, 0, canvas.width, canvas.height);

            const imageData = context.getImageData(0, 0, canvas.width, canvas.height);
            const code = jsQR(imageData.data, imageData.width, imageData.height);

            if (code) {
                const ahora = Date.now();
                
                if (code.data !== ultimoQREscaneado || (ahora - tiempoUltimoEscaneo) > 2000) {
                    ultimoQREscaneado = code.data;
                    tiempoUltimoEscaneo = ahora;
                    escaneoActivo = false;
                    
                    overlay.textContent = 'QR Detectado';
                    overlay.style.backgroundColor = 'rgba(0, 255, 0, 0.5)';
                    overlay.classList.add('show-overlay');
                    
                    registrarAsistencia(code.data);
                }
            }
        }

        requestAnimationFrame(escanearQR);
    }

    // ============================
    // Registrar asistencia vía AJAX
    // ============================
    function registrarAsistencia(rut) {
        if (!rut) {
            mostrarMensaje('RUT no válido', 'error');
            reanudarEscaneo();
            return;
        }

        fetch('/registro-asistencia', {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                rut: rut,
                tipo: tipoRegistroActual
            })
        })
        .then(response => {
            if (response.status === 419) {
                throw new Error('La sesión ha expirado. Por favor, recarga la página.');
            }
            return response.json().then(result => ({ ok: response.ok, result }));
        })
        .then(({ ok, result }) => {
            if (ok) {
                // ✅ CAMBIO: Pasamos el objeto 'result' completo a la función de feedback
                mostrarMensaje(result, 'success');
            } else {
                mostrarMensaje(result.message, 'error');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            mostrarMensaje(error.message || 'Error al registrar asistencia', 'error');
        });
    }

    // ============================
    // Reanudar escaneo
    // ============================
    function reanudarEscaneo() {
        overlay.textContent = 'Escaneando...';
        overlay.style.backgroundColor = 'rgba(0, 0, 0, 0.5)';
        overlay.classList.remove('show-overlay');
        
        ultimoQREscaneado = null;
        
        setTimeout(() => {
            escaneoActivo = true;
        }, 500);
    }

    // ============================
    // Cambiar tipo de registro
    // ============================
    function cambiarTipoRegistro(tipo) {
        tipoRegistroActual = tipo;

        btnIngreso.classList.remove('selected');
        btnSalida.classList.remove('selected');
        btnHorasExtras.classList.remove('selected');

        if (tipo === 'ingreso') btnIngreso.classList.add('selected');
        else if (tipo === 'salida') btnSalida.classList.add('selected');
        else if (tipo === 'horas_extras') btnHorasExtras.classList.add('selected');
    }

    // ============================
    // Event Listeners
    // ============================
    btnIngreso.addEventListener('click', () => cambiarTipoRegistro('ingreso'));
    btnSalida.addEventListener('click', () => cambiarTipoRegistro('salida'));
    btnHorasExtras.addEventListener('click', () => cambiarTipoRegistro('horas_extras'));

    btnSubmitRut.addEventListener('click', () => {
        const rut = inputRut.value.trim();
        if (rut) {
            escaneoActivo = false;
            registrarAsistencia(rut);
            inputRut.value = '';
        } else {
            mostrarMensaje('Por favor, ingresa un RUT válido', 'error');
        }
    });

    inputRut.addEventListener('keypress', (e) => {
        if (e.key === 'Enter') {
            btnSubmitRut.click();
        }
    });

    btnAceptarError.addEventListener('click', () => {
        errorModal.style.display = 'none';
        reanudarEscaneo();
    });

    window.addEventListener('click', (event) => {
        if (event.target === errorModal) {
            errorModal.style.display = 'none';
            reanudarEscaneo();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && errorModal.style.display === 'flex') {
            errorModal.style.display = 'none';
            reanudarEscaneo();
        }
    });

    // ============================
    // ✅ FUNCIÓN DE MENSAJES UNIFICADA Y MEJORADA
    // ============================
    function mostrarMensaje(response, type) {
        const modalContent = errorModal.querySelector('.modal-error-content');
        
        if (type === 'success') {
            modalTitle.textContent = 'REGISTRO EXITOSO';
            modalTitle.style.color = 'var(--verde-principal)';
            modalContent.style.borderColor = 'var(--verde-principal)';

            if (typeof response === 'object' && response.data) {
                const data = response.data;
                errorMessage.innerHTML = `
                    <div class="feedback-details">
                        <p><strong>TIPO:</strong> ${data.tipo}</p>
                        <p><strong>NOMBRES:</strong> ${data.nombres}</p>
                        <p><strong>APELLIDOS:</strong> ${data.apellidos}</p>
                        <p><strong>RUT:</strong> ${data.rut}</p>
                    </div>
                `;
            } else {
                errorMessage.innerHTML = `<p>${response}</p>`;
            }
        } else { // para 'error'
            modalTitle.textContent = 'AVISO';
            modalTitle.style.color = ''; // Vuelve al color por defecto (rojo)
            modalContent.style.borderColor = '#f44336';
            errorMessage.innerHTML = `<p>${response}</p>`;
        }
        
        errorModal.style.display = 'flex';
    }

    // ============================
    // Inicialización
    // ============================
    escaneoActivo = true;
    iniciarCamara();
    cambiarTipoRegistro('ingreso');

    window.addEventListener('beforeunload', () => {
        if (stream) {
            stream.getTracks().forEach(track => track.stop());
        }
    });
});

