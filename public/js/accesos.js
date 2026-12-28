document.querySelectorAll('form[data-confirmar]').forEach((formulario) => {
    formulario.addEventListener('submit', (evento) => {
        if (!window.confirm(formulario.dataset.confirmar)) evento.preventDefault();
    });
});

const copiarClave = document.querySelector('[data-copiar-clave]');
if (copiarClave && navigator.clipboard) {
    copiarClave.hidden = false;
    copiarClave.addEventListener('click', async () => {
        const aviso = document.querySelector('[data-notificar-copia]');
        try {
            await navigator.clipboard.writeText(document.querySelector('#accesos-clave').textContent);
            aviso.textContent = 'Clave copiada.';
        } catch {
            aviso.textContent = 'Selecciona la clave temporal para copiarla.';
        }
    });
}

const formUsuario = document.querySelector('#accesos-usuario');
if (formUsuario) {
    const selectorRol = formUsuario.elements.rol_id;
    const confirmacion = formUsuario.querySelector('[data-confirmacion-admin]');
    const empresas = formUsuario.querySelector('[data-empresas]');
    const alcance = formUsuario.elements.alcance;
    const sincronizarAlcance = () => {
        const administracion = selectorRol.selectedOptions
            ? selectorRol.selectedOptions[0]?.dataset.administracion === '1'
            : true;
        if (administracion) alcance.value = 'todas';
        formUsuario.querySelector('[name="alcance"][value="seleccionadas"]').disabled = administracion;
        empresas.hidden = alcance.value !== 'seleccionadas';
        if (confirmacion) {
            confirmacion.hidden = !administracion;
            confirmacion.querySelector('input').required = administracion;
        }
    };
    formUsuario.addEventListener('change', sincronizarAlcance);
    sincronizarAlcance();
}

const formRol = document.querySelector('#accesos-rol');
if (formRol) {
    const opciones = [...formRol.querySelectorAll('input[data-permiso]')];
    const iniciales = JSON.parse(formRol.dataset.iniciales);
    const porClave = new Map(opciones.map((opcion) => [opcion.value, opcion]));
    const previsualizacion = formRol.querySelector('[data-previsualizacion]');
    const cambios = formRol.querySelector('[data-cambios]');

    const mostrarPermisos = () => {
        const efectivos = opciones.filter((opcion) => opcion.checked && JSON.parse(opcion.dataset.requisitos)
            .every((clave) => porClave.get(clave)?.checked));
        previsualizacion.replaceChildren(...efectivos.map((opcion) => {
            const elemento = document.createElement('li');
            elemento.textContent = opcion.dataset.permiso;
            return elemento;
        }));
        if (cambios) {
            const agregados = efectivos.filter((opcion) => !iniciales.includes(opcion.value));
            const retirados = opciones.filter((opcion) => iniciales.includes(opcion.value) && !efectivos.includes(opcion));
            const detalle = [];
            if (agregados.length) detalle.push('Se agregan: ' + agregados.map((opcion) => opcion.dataset.permiso).join(', ') + '.');
            if (retirados.length) detalle.push('Se retiran: ' + retirados.map((opcion) => opcion.dataset.permiso).join(', ') + '.');
            cambios.textContent = detalle.join(' ') || 'Los permisos se mantienen.';
        }
    };

    formRol.addEventListener('change', (evento) => {
        const opcion = evento.target;
        if (!opcion.matches('input[data-permiso]')) return;
        if (opcion.checked) {
            JSON.parse(opcion.dataset.requisitos).forEach((clave) => {
                porClave.get(clave).checked = true;
            });
        } else {
            const dependientes = opciones.filter((otra) => otra.checked && JSON.parse(otra.dataset.requisitos).includes(opcion.value));
            if (dependientes.length) {
                const nombres = dependientes.map((otra) => otra.dataset.permiso).join(', ');
                if (window.confirm('También se quitarán estos permisos: ' + nombres + '. ¿Continuar?')) {
                    dependientes.forEach((otra) => { otra.checked = false; });
                } else {
                    opcion.checked = true;
                }
            }
        }
        if (formRol.elements.confirmar_cambios) formRol.elements.confirmar_cambios.checked = false;
        mostrarPermisos();
    });
    mostrarPermisos();
}
