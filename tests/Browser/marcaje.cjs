// Prueba local con la base aislada de DemoSeeder y Playwright disponible en Node.
// Se interceptan los envíos de marcas. No ejecutar contra una instalación real.
const { chromium, webkit } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const base = 'http://127.0.0.1:8057';
const salida = process.env.CAPTURAS_ASISTENCIA;
const confirmada = { success: true, message: 'Ingreso registrado a las 07:05.',
    data: { nombres: 'Persona', apellidos: 'Prueba', tipo: 'ingreso', hora: '07:05' } };

async function comprobar(motor, ancho, alto, camara) {
    const browser = await motor.launch(motor === chromium ? { channel: 'chrome' } : {});
    try {
        const page = await browser.newPage({ viewport: { width: ancho, height: alto },
            isMobile: ancho < 900, hasTouch: ancho < 900, deviceScaleFactor: 2 });
        const errores = [];
        const envios = [];
        let consultas = 0;
        let respuesta = 'perdida';
        const foto = async nombre => {
            if (salida) {
                fs.mkdirSync(salida, { recursive: true });
                await page.screenshot({ path: salida + '/' + ancho + '-' + nombre + '.png' });
            }
        };
        page.setDefaultTimeout(12000);
        page.on('pageerror', e => {
            if (!e.message.includes('ViewTransition opt-in disabled')) errores.push(e.message);
        });
        await page.route('**/*', async ruta => {
            const req = ruta.request();
            if (!req.url().startsWith(base + '/')) return ruta.abort();
            if (req.url() === base + '/registro-asistencia' && req.method() === 'POST') {
                envios.push(req.postDataJSON());
                if (respuesta === 'perdida') return ruta.abort();
                return ruta.fulfill({ status: respuesta, json: respuesta === 201 ? confirmada : { message: 'Sesión vencida' } });
            }
            if (req.url().startsWith(base + '/asistencia/confirmacion/')) {
                consultas++;
                assert.ok(req.url().endsWith(envios[0].operacion));
                return ruta.fulfill({ json: confirmada });
            }
            return ruta.continue();
        });

        if (camara) await page.addInitScript(() => {
            window.flujos = [];
            navigator.mediaDevices.getUserMedia = async () => {
                const lienzo = document.createElement('canvas');
                lienzo.width = lienzo.height = 360;
                const ctx = lienzo.getContext('2d');
                ctx.fillStyle = '#fff';
                ctx.fillRect(0, 0, 360, 360);
                const flujo = lienzo.captureStream(12);
                window.flujos.push(flujo);
                window.mostrarQr = async () => {
                    const imagen = new Image();
                    imagen.src = '/trabajadores/1/qr';
                    await imagen.decode();
                    // Una cámara entrega cuadros sucesivos mientras la credencial sigue delante.
                    const repetir = setInterval(() => {
                        if (!flujo.active) return clearInterval(repetir);
                        ctx.drawImage(imagen, 20, 20);
                        flujo.getVideoTracks()[0].requestFrame();
                    }, 100);
                };
                if (window.flujos.length === 1) await new Promise(resolve => { window.aceptar = resolve; });
                return flujo;
            };
        });
        await page.goto(base + '/login');
        await page.fill('[name=usuario]', 'coordinador');
        await page.fill('[name=password]', 'demo-asistencia');
        await page.click('[type=submit]');
        await page.waitForURL('**/inicio');
        await page.goto(base + '/registro-asistencia');
        if (!camara) await page.waitForSelector('#reintentar-camara');
        await foto('lector');
        if (ancho < 900) await page.click('.abrir-rut');
        else await page.focus('#form-rut input');
        await page.fill('#form-rut input', '111111111');
        if (camara) {
            await page.evaluate(() => window.aceptar());
            await page.waitForFunction(() => !window.flujos[0].active);
            await page.evaluate(() => window.mostrarQr());
            await page.waitForTimeout(500);
            assert.equal(envios.length, 0);
        }
        await foto('rut');
        await page.click('[data-abrir=dialogo-faltantes]');
        await page.click('#form-faltantes [type=submit]');
        await page.waitForFunction(() => /Turno del| de |asignadas/.test(document.querySelector('#faltantes-resumen').textContent));
        await page.click('#form-faltantes [data-cerrar]');
        await page.context().setOffline(true);
        await page.waitForSelector('#sin-red');
        assert.ok(await page.isDisabled('#marcar-rut'));
        assert.equal(await page.inputValue('#form-rut input'), '11.111.111-1');
        assert.equal(envios.length, 0);
        await foto('sin-red');
        await page.context().setOffline(false);
        await page.click('#marcar-rut');
        await page.waitForSelector('#verificar-marca');
        assert.equal(envios.length, 1);
        assert.equal(envios[0].origen, 'rut');
        await page.context().setOffline(true);
        await page.waitForTimeout(350);
        for (const [width, height] of [[320,568],[360,640],[740,360],[ancho,alto]]) {
            await page.setViewportSize({ width, height });
            await page.waitForTimeout(180);
            for (const selector of ['#resultado-titulo','#resultado-mensaje','#verificar-marca','#resultado-cerrar']) {
                assert.ok(await page.locator(selector).evaluate(e => {
                    const r = e.getBoundingClientRect();
                    return r.top >= 0 && r.bottom <= innerHeight && r.left >= 0 && r.right <= innerWidth &&
                        e.contains(document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2));
                }), selector + ' queda oculto en ' + width);
            }
            if (width === 320) await foto('pendiente');
        }
        await page.context().setOffline(false);
        await page.click('#verificar-marca');
        await page.waitForSelector('#resultado', { state: 'hidden' });
        assert.equal(consultas, 1);
        assert.equal(envios.length, 1);
        assert.equal(await page.inputValue('#form-rut input'), '');
        const ultima = ancho < 900 ? '#ultima-movil' : '#ultimas li:first-child';
        assert.match(await page.innerText(ultima), /Persona Prueba/);
        assert.match(await page.innerText(ultima), /Ingreso 07:05/);
        await foto('confirmada');
        await page.click('.abrir-rut');
        if (camara) {
            await page.waitForFunction(() => window.flujos.length === 2);
            await page.click('[data-abrir=dialogo-faltantes]');
            await page.evaluate(() => window.mostrarQr());
            await page.waitForTimeout(500);
            assert.equal(envios.length, 1);
            respuesta = 201;
            await page.click('#form-faltantes [data-cerrar]');
            await page.waitForSelector('#resultado');
            assert.equal(envios[1].origen, 'qr');
            await page.waitForSelector('#resultado', { state: 'hidden' });
            await page.waitForTimeout(300);
            assert.equal(envios.length, 2);
        }
        if (ancho < 900) await page.click('.abrir-rut');
        else await page.focus('#form-rut input');
        if (camara) assert.ok(await page.evaluate(() => window.flujos.every(f => !f.active)));
        respuesta = 419;
        await page.fill('#form-rut input', '111111111');
        await page.click('#marcar-rut');
        await page.waitForSelector('#resultado-sesion');
        await foto('sesion');
        assert.deepEqual(errores, []);
        console.log(motor.name(), ancho, 'OK');
    } finally {
        await browser.close();
    }
}

(async () => {
    await comprobar(chromium, 360, 640, true);
    await comprobar(webkit, 390, 844, false);
    await comprobar(chromium, 1366, 768, true);
})().catch(e => { console.error(e); process.exitCode = 1; });
