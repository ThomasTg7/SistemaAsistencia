// public/js/descargar_qr.js

document.addEventListener('DOMContentLoaded', function() {
    const botonesDescarga = document.querySelectorAll('.boton-tarjeta[data-ruta]');

    botonesDescarga.forEach(boton => {
        boton.addEventListener('click', function() {
            const rutaQR = this.getAttribute('data-ruta');
            const nombreArchivo = this.getAttribute('data-nombre');

            descargarQR(rutaQR, nombreArchivo);
        });
    });

    function descargarQR(url, nombre) {
        fetch(url)
            .then(response => {
                if (!response.ok) {
                    throw new Error('Error al descargar el QR');
                }
                return response.blob();
            })
            .then(blob => {
                const link = document.createElement('a');
                const urlBlob = window.URL.createObjectURL(blob);
                link.href = urlBlob;
                link.download = nombre;
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                window.URL.revokeObjectURL(urlBlob);
            })
            .catch(error => {
                console.error('Error:', error);
                alert('No se pudo descargar el código QR');
            });
    }
});
