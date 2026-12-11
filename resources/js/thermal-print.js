import qz from 'qz-tray';

const panel = document.querySelector('[data-thermal-print]');

if (panel) {
    const directButton = panel.querySelector('[data-direct-print]');
    const browserButton = panel.querySelector('[data-browser-print]');
    const reprintButton = panel.querySelector('[data-allow-reprint]');
    const discoverButton = panel.querySelector('[data-discover-printers]');
    const printerSelect = panel.querySelector('[data-printer-select]');
    const widthInput = panel.querySelector('[data-printable-width]');
    const cutInput = panel.querySelector('[data-auto-cut]');
    const status = panel.querySelector('[data-print-status]');
    const storageKey = 'don-bryan-thermal-printer-v1';
    const jobKey = `don-bryan-printed-${location.pathname}`;
    const signedPayloads = new Map();
    let inFlight = false;
    let queued = sessionStorage.getItem(jobKey) === 'queued' || sessionStorage.getItem(jobKey) === 'uncertain';

    const updateQueueControls = () => {
        directButton.disabled = queued || inFlight;
        reprintButton.hidden = !queued;
    };
    updateQueueControls();
    if (queued) {
        status.textContent = 'Ya se intentó enviar este recibo desde esta pestaña. Revisa la impresora antes de autorizar una reimpresión.';
    }

    const say = (message, error = false) => {
        status.textContent = message;
        status.dataset.error = error ? 'true' : 'false';
    };
    const readProfile = () => {
        try { return JSON.parse(localStorage.getItem(storageKey) || '{}'); }
        catch (_) { return {}; }
    };
    const saveProfile = () => {
        try {
            localStorage.setItem(storageKey, JSON.stringify({
                printer: printerSelect.value,
                printableWidth: Number(widthInput.value),
                autoCut: cutInput.checked,
            }));
        } catch (_) { /* La impresión sigue disponible durante esta visita. */ }
    };

    const saved = readProfile();
    if (saved.printer) {
        printerSelect.add(new Option(saved.printer, saved.printer));
        printerSelect.value = saved.printer;
    }
    if (Number.isFinite(saved.printableWidth) && saved.printableWidth >= 60 && saved.printableWidth <= 78) {
        widthInput.value = String(saved.printableWidth);
    }
    cutInput.checked = saved.autoCut === true;
    printerSelect.addEventListener('change', saveProfile);
    widthInput.addEventListener('change', saveProfile);
    cutInput.addEventListener('change', saveProfile);
    browserButton.addEventListener('click', () => window.print());
    reprintButton.addEventListener('click', () => {
        sessionStorage.removeItem(jobKey);
        queued = false;
        updateQueueControls();
        say('Reimpresión autorizada. Revisa que no haya copias anteriores en la impresora.');
    });

    qz.api.setSha256Type(async (payload) => {
        const digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(payload));
        const hash = [...new Uint8Array(digest)].map((byte) => byte.toString(16).padStart(2, '0')).join('');
        signedPayloads.set(hash, payload);
        return hash;
    });
    qz.security.setCertificatePromise((resolve, reject) => {
        fetch(panel.dataset.certificateUrl, { credentials: 'same-origin', cache: 'no-store' })
            .then(async (response) => {
                if (!response.ok) throw new Error('La firma de impresión directa no está configurada en el servidor.');
                resolve(await response.text());
            })
            .catch(reject);
    });
    qz.security.setSignatureAlgorithm('SHA512');
    qz.security.setSignaturePromise((request) => (resolve, reject) => {
        const payload = signedPayloads.get(request);
        signedPayloads.delete(request);
        if (!payload) {
            reject(new Error('No se pudo verificar la solicitud de impresión.'));
            return;
        }
        fetch(panel.dataset.signatureUrl, {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'text/plain',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify({ request, payload }),
        }).then(async (response) => {
            if (!response.ok) throw new Error('No se pudo autorizar la impresión directa.');
            resolve(await response.text());
        }).catch(reject);
    });

    const connect = async () => {
        if (!qz.websocket.isActive()) {
            await qz.websocket.connect({ host: 'localhost', usingSecure: true, retries: 0 });
        }
    };
    const discover = async () => {
        await connect();
        const printers = await qz.printers.find();
        const names = Array.isArray(printers) ? printers : [printers].filter(Boolean);
        const current = printerSelect.value;
        printerSelect.replaceChildren(new Option('Seleccionar impresora térmica', ''));
        names.forEach((name) => printerSelect.add(new Option(name, name)));
        printerSelect.value = names.includes(current) ? current : '';
        if (!printerSelect.value) saveProfile();
        return names;
    };

    const twoCopies = (width) => {
        const slips = [...document.querySelectorAll('article.slip')];
        if (slips.length !== 2) throw new Error('El recibo no contiene las dos copias esperadas.');
        const left = (80 - width) / 2;
        const holder = document.createElement('div');
        holder.style.cssText = 'position:absolute;left:-10000px;top:0;visibility:hidden;width:80mm;';
        const clones = slips.map((slip) => {
            const clone = slip.cloneNode(true);
            clone.className = 'slip';
            clone.style.width = `${width}mm`;
            clone.style.margin = `0 0 0 ${left}mm`;
            holder.append(clone);
            return clone;
        });
        document.body.append(holder);
        const height = Math.max(60, Math.ceil(Math.max(...clones.map((copy) => copy.getBoundingClientRect().height)) * 25.4 / 96) + 12);
        holder.remove();
        if (height > 450) throw new Error('El recibo excede el largo admitido por este perfil térmico.');
        const css = document.querySelector('style[data-receipt-style]').textContent;
        const data = slips.map((slip) => ({
            type: 'pixel',
            format: 'html',
            flavor: 'plain',
            data: `<!doctype html><html lang="es"><head><meta charset="utf-8"><style>${css}\n@page{size:80mm ${height}mm;margin:0}.slip{width:${width}mm;margin:0 0 0 ${left}mm;break-before:auto;page-break-before:auto}.second{break-before:auto;page-break-before:auto}.toolbar{display:none}</style></head><body><article class="slip">${slip.innerHTML}</article></body></html>`,
        }));
        return { height, data };
    };

    discoverButton.addEventListener('click', async () => {
        if (inFlight || queued) return;
        inFlight = true;
        discoverButton.disabled = true;
        say('Buscando impresoras de esta computadora…');
        try {
            const printers = await discover();
            say(printers.length ? 'Selecciona la impresora térmica y guarda su perfil.' : 'No se encontraron impresoras instaladas.', !printers.length);
        } catch (error) {
            say(`No se encontraron impresoras: ${error.message || 'el servicio de impresión no está disponible'}. Inicia QZ Tray y permite el acceso local en Chrome.`, true);
        } finally {
            inFlight = false;
            discoverButton.disabled = false;
        }
    });

    directButton.addEventListener('click', async () => {
        if (inFlight || queued) return;
        inFlight = true;
        directButton.disabled = true;
        say('Conectando con la impresora local…');
        let sent = false;
        try {
            const printers = await discover();
            const printer = printerSelect.value;
            if (!printer || !printers.includes(printer)) {
                say('Selecciona una impresora térmica instalada y pulsa nuevamente “Imprimir 2 copias”.', true);
                printerSelect.focus();
                return;
            }
            const width = Number(widthInput.value);
            if (!Number.isFinite(width) || width < 60 || width > 78) {
                say('El ancho imprimible debe estar entre 60 y 78 mm para un rollo de 80 mm.', true);
                widthInput.focus();
                return;
            }
            saveProfile();
            const { height, data } = twoCopies(width);
            const config = qz.configs.create(printer, {
                units: 'mm',
                size: { width: 80, height, custom: true },
                margins: 0,
                scaleContent: false,
                colorType: 'blackwhite',
                copies: 1,
                jobName: `Recibo ${panel.dataset.receiptCode}`,
            });
            say('Enviando dos copias a la impresora…');
            sessionStorage.setItem(jobKey, 'uncertain');
            await qz.print(config, data);
            sent = true;
            queued = true;
            sessionStorage.setItem(jobKey, 'queued');
            if (cutInput.checked) {
                try {
                    await qz.print(qz.configs.create(printer), [
                        { type: 'raw', format: 'command', flavor: 'hex', data: '1D5600' },
                    ]);
                } catch (_) {
                    say('Dos copias enviadas a la cola. No se pudo confirmar el corte automático; revisa la impresora antes de volver a imprimir.', true);
                    return;
                }
            }
            say('Dos copias enviadas a la cola de la impresora. Revisa la salida antes de volver a imprimir.');
        } catch (error) {
            if (sent) {
                queued = true;
                say('El trabajo pudo haberse enviado. Revisa la impresora antes de intentar otra vez.', true);
            } else if (sessionStorage.getItem(jobKey) === 'uncertain') {
                queued = true;
                say('No se pudo confirmar si la impresora recibió el trabajo. Revísala antes de autorizar una reimpresión.', true);
            } else {
                say(`No se envió el trabajo: ${error.message || 'el servicio de impresión no está disponible'}. Inicia QZ Tray o usa la impresión del navegador.`, true);
            }
        } finally {
            inFlight = false;
            updateQueueControls();
        }
    });
}
