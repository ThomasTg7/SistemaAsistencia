// public/js/funciones_historial.js

// Variables globales
let rutActual = null;

// Obtener CSRF token
const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

// ============================
// Filtrar trabajadores por RUT y por Empresa
// ============================
function filtrarTrabajadores() {
    const empresaSelect = document.getElementById('empresa-filter');
    const searchBar = document.getElementById('search-bar');
    
    const empresaSeleccionada = empresaSelect.value;
    const rutBuscar = searchBar.value.trim().toLowerCase();
    
    const profileCards = document.querySelectorAll('.profile-card');

    profileCards.forEach(card => {
        const rutCard = card.getAttribute('data-rut').toLowerCase();
        const empresaIdCard = card.getAttribute('data-empresa-id');

        const coincideRut = rutCard.includes(rutBuscar);
        const coincideEmpresa = (empresaSeleccionada === "") || (empresaIdCard === empresaSeleccionada);

        if (coincideRut && coincideEmpresa) {
            card.style.display = 'block';
        } else {
            card.style.display = 'none';
        }
    });

    // Actualizar enlaces de descarga cuando cambia el filtro
    actualizarEnlacesDescarga();
}

// ============================
// Actualizar enlaces de descarga de Excel
// ============================
function actualizarEnlacesDescarga() {
    const empresaId = document.getElementById('empresa-filter').value;
    
    // Botón de descarga completa
    const btnCompleto = document.getElementById('btn-descargar-completo');
    if (btnCompleto) {
        const baseUrlCompleto = btnCompleto.getAttribute('data-base-url');
        let urlCompleto = baseUrlCompleto;
        
        if (empresaId) {
            // Añadir el parámetro de empresa si está seleccionado
            urlCompleto = baseUrlCompleto + (baseUrlCompleto.includes('?') ? '&' : '?') + 'empresa_id=' + empresaId;
        }
        
        // Asignar el evento onclick para la descarga filtrada
        btnCompleto.onclick = function() {
            window.location.href = urlCompleto;
        };
    }
    
    // Botón de descarga bruta
    const btnBruto = document.getElementById('btn-descargar-bruto');
    if (btnBruto) {
        const baseUrlBruto = btnBruto.getAttribute('data-base-url');
        let urlBruto = baseUrlBruto;
        
        if (empresaId) {
            // Añadir el parámetro de empresa si está seleccionado
            urlBruto = baseUrlBruto + (baseUrlBruto.includes('?') ? '&' : '?') + 'empresa_id=' + empresaId;
        }
        
        // Asignar el evento onclick para la descarga filtrada
        btnBruto.onclick = function() {
            window.location.href = urlBruto;
        };
    }
}

// ============================
// Ver detalles de un trabajador
// ============================
function verDetalles(rut) {
    rutActual = rut;
    
    document.getElementById('anio-select-detalle').value = '';
    document.getElementById('mes-select-detalle').value = '';
    document.getElementById('dia-select-detalle').value = '';
    
    cargarDetalles(rut);
    
    document.getElementById('details-modal').style.display = 'flex';
}

function cargarDetalles(rut, anio = '', mes = '', dia = '') {
    const modalContent = document.getElementById('modal-content-details');
    modalContent.innerHTML = '<p>Cargando...</p>';
    
    let url = `/historial-asistencia/detalles?rut=${rut}`;
    if (anio) url += `&anio=${anio}`;
    if (mes) url += `&mes=${mes}`;
    if (dia) url += `&dia=${dia}`;
    
    fetch(url, {
        method: 'GET',
        headers: {
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json',
            'Content-Type': 'application/json'
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            mostrarDetalles(data);
        } else {
            modalContent.innerHTML = `<p style="color: red;">Error: ${data.message}</p>`;
        }
    })
    .catch(error => {
        console.error('Error:', error);
        modalContent.innerHTML = '<p style="color: red;">Error al cargar los detalles</p>';
    });
}

function mostrarDetalles(data) {
    const modalContent = document.getElementById('modal-content-details');
    const trabajador = data.trabajador;
    const registros = data.registros;
    
    let html = `
        <div class="worker-info">
            <h3>${trabajador.nombres} ${trabajador.apellidos}</h3>
            <p><strong>Empresa:</strong> ${trabajador.empresa || 'Sin Asignar'}</p>
            <p><strong>RUT:</strong> ${trabajador.rut}</p>
            <p><strong>Turno:</strong> ${trabajador.turno.charAt(0).toUpperCase() + trabajador.turno.slice(1)}</p>
        </div>
    `;
    
    if (registros.length === 0) {
        html += '<p>No se encontraron registros para los filtros seleccionados.</p>';
    } else {
        html += `
            <table class="details-table">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Ingreso</th>
                        <th>Salida</th>
                        <th>Horas Extras</th>
                    </tr>
                </thead>
                <tbody>
        `;
        
        registros.forEach(registro => {
            html += `
                <tr>
                    <td>${registro.fecha}</td>
                    <td>${registro.ingreso || 'Sin registro'}</td>
                    <td>${registro.salida || 'Sin registro'}</td>
                    <td>${registro.horas_extras || 'Sin registro'}</td>
                </tr>
            `;
        });
        
        html += `
                </tbody>
            </table>
        `;
    }
    
    modalContent.innerHTML = html;
}

function cerrarModal() {
    document.getElementById('details-modal').style.display = 'none';
    rutActual = null;
}

// ============================
// Calcular asistencia
// ============================
function abrirModalCalcular(rut) {
    rutActual = rut;
    const modal = document.getElementById('calcular-modal');
    modal.style.display = 'flex';
    
    document.getElementById('calcular-form').reset();
    document.getElementById('resultado-calculo').innerHTML = '';
}

function cerrarModalCalcular() {
    document.getElementById('calcular-modal').style.display = 'none';
    rutActual = null;
}

function enviarCalculo() {
    const fechaInicio = document.getElementById('fecha-inicio').value;
    const fechaFin = document.getElementById('fecha-fin').value;
    
    if (!fechaInicio || !fechaFin) {
        alert('Por favor, seleccione una fecha de inicio y una fecha de fin.');
        return;
    }
    
    if (!rutActual) {
        alert('Error: No se ha seleccionado un trabajador.');
        return;
    }
    
    const resultadoDiv = document.getElementById('resultado-calculo');
    resultadoDiv.innerHTML = '<p style="text-align: center; padding: 20px;">Calculando...</p>';
    
    fetch('/historial-asistencia/calcular', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json',
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({
            rut: rutActual,
            fecha_inicio: fechaInicio,
            fecha_fin: fechaFin
        })
    })
    .then(response => {
        if (!response.ok) {
            return response.json().then(err => { throw new Error(err.message || 'Error en la petición'); });
        }
        return response.json();
    })
    .then(data => {
        if (data.success) {
            mostrarResultadoCalculo(data);
        } else {
            resultadoDiv.innerHTML = `<div style="padding: 20px; color: red; text-align: center;"><strong>Error:</strong> ${data.message}</div>`;
        }
    })
    .catch(error => {
        console.error('Error en cálculo:', error);
        resultadoDiv.innerHTML = `<div style="padding: 20px; color: red; text-align: center;"><strong>Error al calcular:</strong><br>${error.message}</div>`;
    });
}

function mostrarResultadoCalculo(response) {
    const data = response.data;
    const trabajador = response.trabajador;
    const periodo = response.periodo;
    
    const html = `
        <div class="calculation-result">
            <h3>Asistencia de ${trabajador.nombres} ${trabajador.apellidos}</h3>
            <p class="period-text">
                <strong>Período:</strong> ${periodo.inicio} - ${periodo.fin}
            </p>
            <table class="details-table">
                <thead>
                    <tr>
                        <th>Tipo de Registro</th>
                        <th>Cantidad</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong>Ingresos</strong></td>
                        <td>${data.ingreso}</td>
                    </tr>
                    <tr>
                        <td><strong>Salidas</strong></td>
                        <td>${data.salida}</td>
                    </tr>
                    <tr>
                        <td><strong>Horas Extras</strong></td>
                        <td>${data.horas_extras}</td>
                    </tr>
                </tbody>
            </table>
            <div class="total-summary">
                <strong>Total de registros:</strong> ${data.ingreso + data.salida + data.horas_extras}
            </div>
        </div>
    `;
    document.getElementById('resultado-calculo').innerHTML = html;
}

// ============================
// Event Listeners Globales
// ============================
document.addEventListener('DOMContentLoaded', function() {
    const empresaSelect = document.getElementById('empresa-filter');
    const searchBar = document.getElementById('search-bar');

    if (empresaSelect) {
        empresaSelect.addEventListener('change', filtrarTrabajadores);
    }
    if (searchBar) {
        searchBar.addEventListener('input', filtrarTrabajadores);
    }

    // Inicializar enlaces de descarga al cargar la página
    actualizarEnlacesDescarga();

    const btnFiltrar = document.getElementById('btn-filtrar-detalle');
    if (btnFiltrar) {
        btnFiltrar.addEventListener('click', function() {
            const anio = document.getElementById('anio-select-detalle').value;
            const mes = document.getElementById('mes-select-detalle').value;
            const dia = document.getElementById('dia-select-detalle').value;
            if (rutActual) {
                cargarDetalles(rutActual, anio, mes, dia);
            }
        });
    }

    // --- ✅ LÓGICA DE ELIMINACIÓN MODIFICADA ---
    const modalEliminar = document.getElementById('modal-eliminar-asistencia');
    const btnAbrir = document.getElementById('btn-abrir-eliminar-asistencia');
    
    // Solo agregar listeners si los botones existen (solo admin)
    if (modalEliminar && btnAbrir) {
        const btnCerrar = modalEliminar.querySelector('.close-eliminar-asistencia');
        const btnCancelar = document.getElementById('btn-cancelar-eliminar-asistencia');
        const btnConfirmar = document.getElementById('btn-confirmar-eliminar-asistencia');
        const inputClave = document.getElementById('confirmacion-eliminar-asistencia');
        
        btnAbrir.addEventListener('click', () => {
            modalEliminar.style.display = 'flex';
            inputClave.value = '';
            btnConfirmar.disabled = false;
            btnConfirmar.textContent = 'Descargar y Eliminar';
        });
    
        const cerrarEliminarModal = () => modalEliminar.style.display = 'none';
        btnCerrar.addEventListener('click', cerrarEliminarModal);
        btnCancelar.addEventListener('click', cerrarEliminarModal);
        
        btnConfirmar.addEventListener('click', () => {
            if (inputClave.value.trim() !== 'ELIMINAR') {
                alert('Clave incorrecta. Debe escribir: ELIMINAR');
                return;
            }
            
            // 1. Deshabilitar botón para evitar doble click
            btnConfirmar.disabled = true;
            btnConfirmar.textContent = 'Procesando...';

            // 2. Iniciar la descarga del backup completo (ruta sin filtros)
            alert('Iniciando la descarga del BACKUP COMPLETO. Por favor, espera a que la descarga comience antes de cerrar esta página.');
            window.location.href = '/historial-asistencia/backup-completo'; // Ruta de backup

            // 3. Esperar 5 segundos para que la descarga inicie
            setTimeout(() => {
                
                // 4. Enviar la petición de eliminación al servidor
                fetch('/historial-asistencia/eliminar-todo', { // Ruta de eliminación
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        clave: 'ELIMINAR' // Enviar la clave para validación
                    })
                })
                .then(response => {
                    if (!response.ok) {
                        // Si la respuesta no es OK, leer el JSON de error
                        return response.json().then(err => {
                            throw new Error(err.message || 'Error desconocido del servidor');
                        });
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.success) {
                        alert('¡Éxito! ' + data.message + '\nLa página se recargará.');
                        // Recargar la página para ver los cambios (lista vacía)
                        window.location.reload();
                    } else {
                        // Si el servidor devuelve success: false (p.ej. clave incorrecta)
                        alert('Error: ' + data.message);
                        btnConfirmar.disabled = false;
                        btnConfirmar.textContent = 'Descargar y Eliminar';
                    }
                })
                .catch(error => {
                    console.error('Error al eliminar:', error);
                    alert('Error grave al procesar la eliminación:\n' + error.message);
                    // Reactivar el botón si falla
                    btnConfirmar.disabled = false;
                    btnConfirmar.textContent = 'Descargar y Eliminar';
                });

            }, 5000); // 5 segundos de espera

        });

        window.addEventListener('click', function(event) {
            if (event.target == modalEliminar) cerrarEliminarModal();
        });
    }

    // Listeners generales para cerrar modales al hacer clic fuera
    window.addEventListener('click', function(event) {
        if (event.target == document.getElementById('details-modal')) cerrarModal();
        if (event.target == document.getElementById('calcular-modal')) cerrarModalCalcular();
    });
});
