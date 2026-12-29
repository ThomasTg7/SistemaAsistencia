// El libro se envía una vez. La revisión vive solo mientras está abierta esta página.
(() => {
    const el = id => document.getElementById(id);
    const panel = el('dialogo-importar'), form = el('form-importar'), vista = el('revision');
    const detalle = el('xl-detalle'), contenido = el('xl-contenido'), pie = el('xl-pie');
    const archivo = form.elements.archivo, buscar = el('xl-buscar'), info = el('xl-info');
    const error = vista.querySelector('.error'), ruta = '/trabajadores/importar';
    const categorias = { todas: 'Todas', error: 'Errores', 'xl-aviso': 'Avisos', nueva: 'Listas',
        existente: 'Existentes', reingreso: 'Reingresos', excluida: 'Excluidas' };
    const estados = { error: 'Corregir', nueva: 'Lista', existente: 'Existente', reingreso: 'Reingreso', excluida: 'Excluida' };
    const clave = valor => String(valor ?? '').normalize('NFD').toLowerCase().replace(/[^a-z0-9]/g, '');
    const boton = (texto, accion, clase = 'b claro') => {
        const b = crear('button', texto, clase);
        b.type = 'button';
        b.onclick = accion;
        return b;
    };
    function lista(opciones, vacio = 'Selecciona…') {
        const control = crear('select');
        control.add(new Option(vacio, ''));
        for (const [valor, texto] of opciones) control.add(new Option(texto, valor));
        return control;
    }
    function campo(titulo, control) {
        const label = crear('label', titulo);
        label.append(control);
        return label;
    }
    let libro, datos, revision, historial, filtro, pagina, guardado, ocupado = false;
    const numeros = () => Object.keys(datos.filas).map(Number);
    const incluidas = (d = datos) => Object.fromEntries(Object.entries(d.filas).filter(([n]) => !d.excluidas[n]));
    const estado = n => datos.excluidas[n] ? 'excluida' : revision[n].estado;
    function avisos(n, fila = datos.filas[n], resultado = revision[n]) {
        const mensajes = Object.values(resultado?.avisos ?? {});
        for (const [k, celda] of Object.entries(libro.formulas[n] ?? {})) {
            if (!fila[datos.mapeo[k] || k]) mensajes.push('Fórmula sin resultado en ' + celda + '. Completa el dato si corresponde.');
        }
        return mensajes;
    }
    const tieneAviso = n => !datos.excluidas[n] && avisos(n).length > 0;
    const coincide = n => filtro === 'todas' || (filtro === 'xl-aviso' ? tieneAviso(n) : estado(n) === filtro && (filtro !== 'nueva' || !tieneAviso(n)));
    function visibles() {
        const termino = clave(buscar.value);
        return numeros().filter(n => {
            if (!coincide(n)) return false;
            const f = datos.filas[n];
            return !termino || [n, [f.nombres, f.apellidos].join(' '), f.rut, f.empresa, f.turno].some(v => clave(v).includes(termino));
        });
    }
    const seleccionar = tipo => numeros().filter(n => estado(n) === tipo);

    const progreso = crear('progress');
    progreso.setAttribute('aria-label', 'Procesando planilla');
    panel.querySelector('h2').after(progreso);
    progreso.hidden = true;
    form.onsubmit = e => e.preventDefault();
    archivo.onchange = async () => {
        if (!archivo.files.length) return;
        const f = archivo.files[0], carga = new FormData();
        carga.append('archivo', f);
        carga.append('editable', '1');
        const mensaje = form.querySelector('.error');
        mensaje.textContent = '';
        progreso.hidden = false;
        archivo.disabled = true;
        const r = await api(ruta, 'POST', carga, 90000);
        progreso.hidden = true;
        archivo.disabled = false;
        if (archivo.files[0] !== f || !panel.open) return;
        archivo.value = '';
        mensaje.textContent = r.ok ? '' : textoError(r);
        if (!r.ok) return;
        libro = r.datos.editor;
        datos = { filas: libro.filas, excluidas: {}, mapeo: {} };
        revision = r.datos.revision;
        historial = [];
        guardado = false;
        el('xl-salir').hidden = false;
        filtro = 'todas';
        pagina = 0;
        buscar.value = error.textContent = '';
        el('xl-archivo').textContent = f.name;
        form.hidden = true;
        vista.hidden = false;
        el('titulo-importar').textContent = 'Revisar personas';
        panel.scrollTop = 0;
        pintar();
    };
    function salir() {
        if (ocupado) return;
        if (historial.length && !confirm('Se perderán las correcciones que no hayas descargado o confirmado. ¿Continuar?')) return;
        if (guardado) return location.reload();
        vista.hidden = true;
        form.hidden = false;
        el('titulo-importar').textContent = 'Cargar personas con Excel';
        panel.scrollTop = 0;
        libro = datos = revision = historial = null;
        for (const zona of ['xl-tabla','xl-columnas','xl-acciones','xl-paginas','xl-contenido','xl-pie']) el(zona).replaceChildren();
        buscar.value = el('xl-archivo').textContent = '';
    }
    el('xl-salir').onclick = salir;
    el('xl-cerrar').onclick = () => { salir(); if (vista.hidden) panel.close(); };
    panel.oncancel = e => { if (!vista.hidden) { e.preventDefault(); el('xl-cerrar').click(); } };
    panel.addEventListener('click', e => { if (e.target === panel && !vista.hidden) e.stopPropagation(); });
    panel.onclose = () => { archivo.value = ''; };
    buscar.oninput = () => { pagina = 0; pintarTabla(); };

    function bloquear(valor) {
        ocupado = valor;
        progreso.hidden = !valor;
        vista.inert = valor;
        detalle.inert = valor;
        if (valor) error.textContent = '';
    }
    async function actualizar(cambio, deshacer = false) {
        if (ocupado) return;
        const propuesta = structuredClone(datos);
        if (cambio) cambio(propuesta);
        const siguiente = deshacer ? historial.at(-1) : propuesta;
        const filas = incluidas(siguiente);
        bloquear(true);
        info.textContent = 'Validando las filas…';
        const r = Object.keys(filas).length ? await api(ruta, 'POST', { filas }, 90000) : { ok: true, datos: { revision: {} } };
        bloquear(false);
        if (!r.ok) {
            info.textContent = '';
            mostrarError(error, textoError(r));
            return;
        }
        if (deshacer) historial.pop();
        else if (cambio) {
            historial.push(datos);
            if (historial.length > 30) historial.shift();
        }
        datos = siguiente;
        revision = r.datos.revision;
        pintar();
    }
    el('xl-deshacer').onclick = () => actualizar(null, true);

    function pintar() {
        const filtros = el('xl-filtros'), acciones = el('xl-acciones');
        filtros.replaceChildren();
        acciones.replaceChildren();
        for (const [tipo, titulo] of Object.entries(categorias)) {
            const cantidad = tipo === 'todas' ? numeros().length : tipo === 'xl-aviso' ? numeros().filter(tieneAviso).length :
                seleccionar(tipo).filter(n => tipo !== 'nueva' || !tieneAviso(n)).length;
            if (!cantidad && filtro !== tipo && ['excluida', 'reingreso'].includes(tipo)) continue;
            const b = boton(titulo + ' · ' + cantidad, () => { filtro = tipo; pagina = 0; pintar(); }, 'xl-filtro ' + tipo);
            b.setAttribute('aria-pressed', filtro === tipo);
            filtros.append(b);
        }
        el('xl-deshacer').disabled = !historial.length;
        el('xl-descargar').disabled = !Object.keys(incluidas()).length;
        for (const tipo of ['nueva', 'reingreso']) {
            const total = seleccionar(tipo).length;
            if (tipo === 'reingreso' && (!total || vista.dataset.reactivar !== '1')) continue;
            const b = boton((tipo === 'nueva' ? 'Agregar ' : 'Reingresar ') + total + (total === 1 ? ' persona' : ' personas'),
                () => confirmar(tipo), tipo === 'nueva' ? 'b' : 'b claro');
            b.disabled = !total;
            acciones.append(b);
        }
        pintarColumnas();
        pintarTabla();
    }
    function pintarTabla() {
        const tabla = el('xl-tabla'), paginas = el('xl-paginas'), filas = visibles();
        const max = Math.max(0, Math.ceil(filas.length / 25) - 1);
        pagina = Math.min(pagina, max);
        tabla.replaceChildren();
        paginas.replaceChildren();
        info.textContent = filas.length ? (filas.length === 1 ? '1 fila' : filas.length + ' filas') +
            ' en la vista. Pulsa un nombre o un aviso para editar.' : 'No hay filas con este filtro.';
        el('xl-lote').disabled = !filas.some(n => !datos.excluidas[n]);
        const cabecera = crear('div', '', 'xl-fila xl-cabecera');
        for (const titulo of ['Fila', 'Persona y RUT', 'Empresa y turno', 'Ingreso', 'Estado', '']) cabecera.append(crear('span', titulo));
        if (filas.length) tabla.append(cabecera);
        for (const n of filas.slice(pagina * 25, pagina * 25 + 25)) {
            const f = datos.filas[n], tipo = estado(n), fila = crear('div', '', 'xl-fila');
            const editar = boton([f.nombres, f.apellidos].filter(Boolean).join(' ') || 'Sin nombre', () => editarFila(n), 'xl-nombre');
            editar.append(crear('small', f.rut || 'Sin RUT'));
            const empresa = crear('span', f.empresa || 'Sin empresa');
            empresa.append(crear('small', f.turno || 'Sin turno'));
            const revisar = tipo === 'nueva' && tieneAviso(n);
            const accion = boton(revisar ? 'Revisar' : estados[tipo], () => editarFila(n), 'xl-estado ' + (revisar ? 'xl-aviso' : tipo));
            const excluir = boton(datos.excluidas[n] ? 'Incluir' : 'Excluir', () => actualizar(d => { d.excluidas[n] = !d.excluidas[n]; }), 'enlace');
            fila.append(crear('span', String(n)), editar, empresa, crear('span', f.fecha_ingreso || 'Sin fecha'), accion, excluir);
            if (!datos.excluidas[n]) {
                for (const [clase, textos] of [['error', Object.values(revision[n].errores)], ['xl-aviso', avisos(n)]]) {
                    if (textos.length) fila.append(boton(textos.join(' '), () => editarFila(n), 'xl-mensaje ' + clase));
                }
            }
            tabla.append(fila);
        }
        if (max) {
            const ir = paso => { pagina += paso; pintarTabla(); tabla.scrollIntoView(); };
            if (pagina) paginas.append(boton('Anterior', () => ir(-1)));
            paginas.append(crear('span', 'Página ' + (pagina + 1) + ' de ' + (max + 1)));
            if (pagina < max) paginas.append(boton('Siguiente', () => ir(1)));
        }
    }
    function pintarColumnas() {
        const zona = el('xl-columnas');
        zona.replaceChildren();
        for (const [letra, titulo] of Object.entries(libro.omitidas)) {
            const destino = datos.mapeo[letra];
            if (destino) {
                zona.append(crear('p', letra + ' · ' + titulo + ' → ' + libro.titulos[destino]));
                continue;
            }
            const bloque = crear('div', '', 'xl-barra xl-aviso');
            const selector = lista(Object.entries(libro.titulos), 'No importar');
            const etiqueta = campo(letra + ' · ' + titulo + ' (se omitirá)', selector);
            const aplicar = boton('Asignar columna', () => {
                const k = selector.value;
                if (!k) return;
                const filas = numeros().filter(n => libro.extras[n]?.[letra] != null);
                const llenas = filas.filter(n => datos.filas[n][k]).length;
                if (!confirm('Copiar ' + filas.length + ' valores a ' + libro.titulos[k] + '. Se reemplazarán ' + llenas + ' valores, incluidas las filas excluidas que tengan datos. ¿Continuar?')) return;
                actualizar(d => {
                    d.mapeo[letra] = k;
                    for (const n of filas) d.filas[n][k] = libro.extras[n][letra];
                });
            });
            aplicar.disabled = true;
            selector.onchange = () => { aplicar.disabled = !selector.value; };
            bloque.append(etiqueta, aplicar);
            zona.append(bloque);
        }
    }

    function abrir(titulo, accion, guardar) {
        el('xl-titulo').textContent = titulo;
        contenido.replaceChildren();
        const aceptar = boton(accion, guardar, 'b');
        pie.replaceChildren(aceptar, boton('Cancelar', () => detalle.close()));
        detalle.showModal();
        detalle.scrollTop = 0;
        return aceptar;
    }
    function empresaDe(nombre) {
        const opciones = libro.empresas.filter(e => clave(e.nombre) === clave(nombre));
        return opciones.length === 1 ? opciones[0] : opciones.find(e => e.nombre === nombre);
    }
    function control(k, valor, empresa) {
        let entrada;
        const opciones = k === 'empresa' ? libro.empresas.map(e => e.nombre) : k === 'turno' ? empresaDe(empresa)?.turnos ?? [] :
            k === 'sistema_salud' ? ['FONASA', 'ISAPRE'] : null;
        if (opciones) {
            entrada = lista(opciones.map(v => [v, v]), 'Sin indicar');
            if (valor) {
                const iguales = opciones.filter(v => clave(v) === clave(valor));
                if (!opciones.includes(valor) && iguales.length === 1) valor = iguales[0];
                if (!opciones.includes(valor)) entrada.add(new Option(valor + ' (revisar)', valor));
                entrada.value = valor;
            }
        } else {
            entrada = crear('input');
            if (k === 'fecha_ingreso') {
                entrada.type = 'date';
                const partes = valor?.match(/^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})$/);
                if (partes) valor = [partes[3], partes[2].padStart(2,'0'), partes[1].padStart(2,'0')].join('-');
            }
            entrada.value = valor ?? '';
            if (k === 'rut') entrada.dataset.formatoRut = '';
        }
        entrada.name = k;
        return entrada;
    }
    function editarFila(n) {
        const fila = { ...datos.filas[n] }, campos = {}, mensajes = crear('div', '', 'xl-mensajes');
        const aceptar = abrir('Editar fila ' + n, 'Aplicar cambios', () => {
            detalle.close();
            actualizar(d => { d.filas[n] = fila; });
        });
        const grupo = crear('div', '', 'xl-campos');
        mensajes.setAttribute('aria-live', 'polite');
        contenido.append(mensajes, grupo);
        if (estado(n) === 'existente') mensajes.append(crear('p', 'Esta ficha ya existe. Los cambios solo afectan la planilla.'));
        if (estado(n) === 'reingreso') mensajes.append(crear('p', 'Solo se actualizará el ingreso. Se conservará la ficha.'));
        const validacion = crear('div');
        mensajes.append(validacion);
        let version = 0, reloj;
        function mostrar(r) {
            validacion.replaceChildren();
            for (const [k,c] of Object.entries(campos)) c.setAttribute('aria-invalid', Boolean(r.errores[k]));
            for (const texto of Object.values(r.errores)) validacion.append(crear('p', texto, 'error'));
            for (const texto of avisos(n, fila, r)) validacion.append(crear('p', texto, 'xl-aviso'));
            if (!validacion.childNodes.length) validacion.append(crear('p', estados[r.estado] + ' · Sin observaciones', 'nueva'));
        }
        function validar() {
            clearTimeout(reloj);
            const solicitud = ++version;
            validacion.textContent = 'Validando…';
            reloj = setTimeout(async () => {
                const filas = incluidas();
                filas[n] = fila;
                const r = await api(ruta, 'POST', { filas }, 90000);
                if (version !== solicitud || !detalle.open) return;
                if (r.ok) mostrar(r.datos.revision[n]);
                else validacion.textContent = textoError(r);
            }, 400);
        }
        function conectar(k) {
            const entrada = control(k, fila[k], fila.empresa);
            entrada.oninput = () => {
                fila[k] = entrada.value;
                if (k === 'empresa') campos.turno.replaceWith(conectar('turno'));
                validar();
            };
            campos[k] = entrada;
            return entrada;
        }
        for (const [k, titulo] of Object.entries(libro.titulos)) {
            const entrada = conectar(k);
            const label = campo(titulo, entrada);
            if (k === 'fecha_ingreso' && fila[k] && !entrada.value) label.append(crear('small', 'Original: ' + fila[k]));
            grupo.append(label);
        }
        detalle.onclose = () => { clearTimeout(reloj); version++; };
        if (revision[n]) mostrar(revision[n]); else validar();
        aceptar.title = 'Volver a validar toda la planilla';
    }

    el('xl-lote').onclick = () => {
        const filas = visibles().filter(n => !datos.excluidas[n]);
        const selector = lista(['empresa','turno','fecha_ingreso'].map(k => [k, libro.titulos[k]]));
        const zona = crear('div', '', 'campos');
        let grupo, valor;
        const aplicar = abrir('Corregir en grupo', 'Aplicar', () => {
            const k = selector.value, nuevo = valor.value;
            detalle.close();
            actualizar(d => { for (const n of grupo) d.filas[n][k] = nuevo; });
        });
        aplicar.disabled = true;
        contenido.append(crear('p', 'Solo se cambiarán las filas del filtro y la búsqueda actuales, en todas las páginas. Las excluidas se conservan.'), campo('Dato a corregir', selector), zona);
        selector.onchange = () => {
            zona.replaceChildren();
            aplicar.disabled = true;
            const k = selector.value;
            if (!k) return;
            const grupos = new Map();
            for (const n of filas) {
                const v = datos.filas[n][k] || '';
                if (!grupos.has(v)) grupos.set(v, []);
                grupos.get(v).push(n);
            }
            const opciones = [...grupos].map(([v,ns],i) => [String(i), (v || 'Sin dato') + ' · ' + ns.length]);
            const original = lista(opciones, 'Todos los valores · ' + filas.length);
            if (grupos.size > 1) {
                original.add(new Option('Elige las filas a cambiar…', 'pendiente'), 0);
                original.value = 'pendiente';
            }
            function preparar() {
                if (original.value === 'pendiente') {
                    aplicar.disabled = true;
                    zona.replaceChildren(campo('Valor actual', original));
                    return;
                }
                grupo = original.value === '' ? filas : [...grupos.values()][Number(original.value)];
                aplicar.textContent = 'Aplicar a ' + grupo.length + ' filas';
                aplicar.disabled = true;
                if (k === 'turno') {
                    const comunes = grupo.map(n => empresaDe(datos.filas[n].empresa)?.turnos ?? [])
                        .reduce((a,b) => a.filter(t => b.includes(t)));
                    valor = lista(comunes.map(t => [t,t]), comunes.length ? 'Selecciona…' : 'Filtra por empresa o corrígela primero');
                } else valor = control(k);
                valor.oninput = () => { aplicar.disabled = !valor.value; };
                zona.replaceChildren(campo('Valor actual', original), campo('Nuevo valor', valor));
            }
            original.onchange = preparar;
            preparar();
        };
    };
    function confirmar(tipo) {
        const seleccion = seleccionar(tipo), reactivar = tipo === 'reingreso';
        const alertas = seleccion.filter(tieneAviso);
        const omitidas = Object.keys(libro.omitidas).filter(k => !datos.mapeo[k]);
        const aceptar = abrir('Confirmar importación', reactivar ? 'Confirmar reingresos' : 'Confirmar altas', async () => {
            detalle.close();
            bloquear(true);
            info.textContent = 'Guardando…';
            const r = await api(ruta, 'POST', { filas: incluidas(), confirmar: true, reactivar, seleccion }, 90000);
            bloquear(false);
            if (r.ok) {
                guardado = true;
                el('xl-salir').hidden = true;
                historial = [];
                filtro = 'todas';
                buscar.value = '';
                pagina = 0;
                await actualizar();
                info.textContent = r.datos.message + ' Puedes seguir revisando o cerrar para actualizar la lista.';
                panel.scrollTop = 0;
            } else {
                if (r.estado === 409) await actualizar();
                if (r.estado !== 409) info.textContent = '';
                mostrarError(error, textoError(r));
            }
        });
        if (filtro !== 'todas' || buscar.value) {
            contenido.append(crear('p', 'Se incluyen también las personas fuera del filtro y de esta página. Puedes excluirlas antes de confirmar.', 'xl-aviso'));
        }
        contenido.append(crear('strong', (reactivar ? 'Reingresos: ' : 'Personas nuevas: ') + seleccion.length),
            crear('p', seleccionar('error').length + ' con errores · ' + seleccionar('excluida').length + ' excluidas · ' + seleccionar('existente').length + ' existentes sin cambios.'),
            crear('p', reactivar ? 'Se conserva cada ficha y se registra solo el reingreso. Las altas quedan pendientes.' : 'Los reingresos se confirman por separado.'));
        if (omitidas.length) contenido.append(crear('p', 'Se omitirán estas columnas: ' + omitidas.map(k => libro.omitidas[k]).join(', '), 'xl-aviso'));
        for (const n of alertas) contenido.append(crear('p', 'Fila ' + n + ' · ' + avisos(n).join(' '), 'xl-aviso'));
        if (alertas.length || omitidas.length) {
            const check = crear('input');
            check.type = 'checkbox';
            const label = crear('label', '', 'casilla');
            label.append(check, 'Revisé y acepto los avisos');
            contenido.append(label);
            aceptar.disabled = true;
            check.onchange = () => { aceptar.disabled = !check.checked; };
        }
    }
    el('xl-descargar').onclick = async () => {
        if (!confirm('La copia contendrá las filas incluidas, incluso las que tengan errores. Solo se copiarán los datos de las columnas asignadas, sin fórmulas. ¿Descargar?')) return;
        bloquear(true);
        info.textContent = 'Preparando Excel…';
        try {
            const r = await fetch(ruta, { method: 'POST', headers: {
                'Content-Type': 'application/json', Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            }, body: JSON.stringify({ filas: incluidas(), descargar: true }) });
            if (!r.ok || !r.headers.get('Content-Disposition')?.includes('attachment')) throw new Error();
            const a = crear('a');
            a.href = URL.createObjectURL(await r.blob());
            a.download = 'Personas_corregidas.xlsx';
            a.click();
            setTimeout(() => URL.revokeObjectURL(a.href), 60000);
            info.textContent = 'Excel generado. El archivo original se conserva.';
        } catch {
            info.textContent = '';
            mostrarError(error, 'No se pudo descargar la copia. Revisa la conexión y la sesión.');
        } finally { bloquear(false); }
    };
})();
