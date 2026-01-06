// form.js — Validaciones (RUT, edad, licencia), Teléfono internacional,
// Dropzone CV (PDF/DOC/DOCX), envío AJAX y modal unificado
(() => {
  const $ = s => document.querySelector(s);

  const form          = $('#apply-form');
  if (!form) return;

  const cargo         = $('#cargo');
  const licenciaWrap  = $('#licencia-wrap');
  const licencia      = $('#licencia');
  const rut           = $('#rut');
  const fechaNac      = $('#fecha_nacimiento');
  const comentarios   = $('#comentarios');
  const help          = $('#minlen-help');
  const phone         = $('#numero_contacto');
  const drop          = $('#cv-drop');
  const cvInput       = $('#cv-input');
  const cvInfo        = $('#cv-file-info');

  const submitBtn     = form.querySelector('button[type="submit"]');
  const endpoint      = form.getAttribute('action') || window.location.href;

  // CSRF
  const csrf =
    document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ||
    form.querySelector('input[name="_token"]')?.value || '';

  // ----- util modal -----
  function notify(type = 'info', messages = []) {
    if (window.AGROPLUS?.notify) {
      window.AGROPLUS.notify(type, Array.isArray(messages) ? messages : [String(messages)]);
    } else {
      alert((Array.isArray(messages) ? messages : [String(messages)]).join('\n'));
    }
  }

  function setBusy(busy) {
    if (!submitBtn) return;
    submitBtn.disabled = !!busy;
    if (busy) {
      submitBtn.dataset._label = submitBtn.textContent;
      submitBtn.textContent = 'Enviando...';
    } else {
      submitBtn.textContent = submitBtn.dataset._label || 'Enviar postulación';
    }
  }

  // 1) Toggle "licencia" según cargo
  function toggleLicencia() {
    if (!cargo || !licenciaWrap) return;
    if (cargo.value === 'Paletizador/a') {
      licenciaWrap.classList.remove('hidden');
    } else {
      licenciaWrap.classList.add('hidden');
      if (licencia) licencia.value = '';
    }
  }
  cargo?.addEventListener('change', toggleLicencia);
  document.addEventListener('DOMContentLoaded', toggleLicencia);

  // Prefijar cargo al hacer clic en las cards
  document.querySelectorAll('[data-role]').forEach(btn => {
    btn.addEventListener('click', () => {
      const role = btn.getAttribute('data-role');
      if (!cargo) return;
      cargo.value = role === 'Packing' ? 'Operario/a de Packing' : 'Paletizador/a';
      cargo.dispatchEvent(new Event('change'));

      // scroll con offset para que el header no tape el título
      const target = document.getElementById('postulacion');
      if (target) {
        const header = document.querySelector('header');
        const h = header?.offsetHeight || 0;
        const extra = 12;
        const top = target.getBoundingClientRect().top + window.pageYOffset - (h + extra);
        window.scrollTo({ top, behavior: 'smooth' });
      }
    });
  });

  // 2) RUT: sólo números + guion + K (forzamos K mayúscula). SIN puntos.
  if (rut) {
    rut.addEventListener('input', () => {
      let v = rut.value.toUpperCase();
      v = v.replace(/[.\s]/g, '');        // sin puntos/espacios
      v = v.replace(/[^0-9K-]/g, '');     // solo dígitos, K y guion

      // un solo guion (el primero); DV sin guiones
      const firstDash = v.indexOf('-');
      if (firstDash !== -1) {
        const left = v.slice(0, firstDash + 1).replace(/-/g, '-');
        const right = v.slice(firstDash + 1).replace(/-/g, '');
        v = left + right;
      }

      // largo máximo: 10 (8 dígitos + '-' + DV)
      if (v.length > 10) v = v.slice(0, 10);
      rut.value = v;
      rut.setCustomValidity('');
    });

    rut.addEventListener('blur', () => {
      const re = /^\d{7,8}-[\dK]$/;
      if (rut.value && !re.test(rut.value)) {
        rut.setCustomValidity('Formato de RUT inválido. Usa 7 u 8 dígitos, guion y DV (0–9 o K), SIN puntos. Ej: 7558592-6 o 21388713-0.');
      } else {
        rut.setCustomValidity('');
      }
    });
  }

  // 3) Fecha de nacimiento: ≥ 18 años (máximo seleccionable)
  function setMaxDate18() {
    if (!fechaNac) return;
    const today = new Date();
    const max = new Date(today.getFullYear() - 18, today.getMonth(), today.getDate());
    const yyyy = max.getFullYear();
    const mm = String(max.getMonth() + 1).padStart(2, '0');
    const dd = String(max.getDate()).padStart(2, '0');
    fechaNac.setAttribute('max', `${yyyy}-${mm}-${dd}`);
  }
  setMaxDate18();

  function isAdult(value) {
    if (!value) return false;
    const dob = new Date(value + 'T00:00:00');
    if (isNaN(dob.getTime())) return false;
    const now = new Date();
    let age = now.getFullYear() - dob.getFullYear();
    const m = now.getMonth() - dob.getMonth();
    if (m < 0 || (m === 0 && now.getDate() < dob.getDate())) age--;
    return age >= 18;
  }

  fechaNac?.addEventListener('change', () => {
    if (fechaNac.value && !isAdult(fechaNac.value)) {
      fechaNac.setCustomValidity('Debes tener al menos 18 años para postular.');
    } else {
      fechaNac.setCustomValidity('');
    }
  });

  // 4) Teléfono internacional: solo dígitos y un "+" opcional al inicio (máx 15)
  const phoneRe = /^(?:\+\d{1,14}|\d{1,15})$/;

  if (phone) {
    phone.addEventListener('input', () => {
      let v = (phone.value || '').replace(/\s+/g, ''); // quitar espacios
      // mantener solo dígitos y "+"
      v = v.replace(/[^\d+]/g, '');
      // si hay "+", forzarlo al inicio y solo uno
      const hasPlus = v.includes('+');
      const digits = v.replace(/[^\d]/g, '');
      v = (hasPlus ? '+' : '') + digits;
      // tope 15
      if (v.length > 15) v = v.slice(0, 15);
      phone.value = v;
      phone.setCustomValidity('');
    });

    phone.addEventListener('blur', () => {
      const val = (phone.value || '').trim();
      if (!val) {
        phone.setCustomValidity('El número de contacto es obligatorio.');
      } else if (!phoneRe.test(val)) {
        phone.setCustomValidity('El número debe contener solo dígitos y, opcionalmente, un “+” al inicio (máx. 15 caracteres).');
      } else {
        phone.setCustomValidity('');
      }
    });
  }

  // 5) CV Dropzone (opcional) — acepta PDF y Word (DOC/DOCX)
  const MAX_SIZE = 10 * 1024 * 1024; // 10MB
  const ALLOWED_MIME = new Set([
    'application/pdf',
    'application/msword', // .doc
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document', // .docx
  ]);
  const ALLOWED_EXT = new Set(['pdf', 'doc', 'docx']);

  function setCvInfo(file) {
    if (!cvInfo) return;
    if (!file) { cvInfo.textContent = ''; return; }
    cvInfo.textContent = `Archivo: ${file.name} – ${(file.size/1024/1024).toFixed(2)} MB`;
  }

  function isAllowedFile(file) {
    if (!file) return true;
    if (ALLOWED_MIME.has(file.type)) return true;
    // fallback por extensión (algunos navegadores no llenan type correctamente)
    const ext = (file.name.split('.').pop() || '').toLowerCase();
    return ALLOWED_EXT.has(ext);
  }

  function validateCvFile(file) {
    if (!file) return { ok: true }; // opcional
    if (!isAllowedFile(file)) {
      return { ok: false, msg: 'El CV debe ser PDF o Word (.doc/.docx).' };
    }
    if (file.size > MAX_SIZE) {
      return { ok: false, msg: 'El CV supera los 10 MB.' };
    }
    return { ok: true };
  }

  if (drop && cvInput) {
    ['dragenter','dragover'].forEach(ev =>
      drop.addEventListener(ev, e => { e.preventDefault(); drop.style.background = '#eaf6ee'; })
    );
    ['dragleave','drop'].forEach(ev =>
      drop.addEventListener(ev, e => { e.preventDefault(); drop.style.background = '#f4fbf6'; })
    );

    drop.addEventListener('drop', e => {
      const dt = e.dataTransfer;
      if (!dt || !dt.files?.[0]) return;
      const file = dt.files[0];
      const v = validateCvFile(file);
      if (!v.ok) { notify('error', [v.msg]); return; }
      cvInput.files = dt.files;
      setCvInfo(file);
    });

    drop.addEventListener('click', () => cvInput.click());
    cvInput.addEventListener('change', () => {
      const f = cvInput.files?.[0];
      const v = validateCvFile(f);
      if (!v.ok) {
        notify('error', [v.msg]);
        cvInput.value = '';
        setCvInfo(null);
        return;
      }
      setCvInfo(f);
    });
  }

  // 6) Comentarios (opcional con mínimo 30 si se escribe)
  comentarios?.addEventListener('input', () => {
    const len = (comentarios.value || '').trim().length;
    if (help) {
      help.textContent = len === 0
        ? 'Si escribes, deben ser al menos 30 caracteres.'
        : (len < 30 ? `Te faltan ${30 - len} caracteres…` : '¡Perfecto!');
    }
  });

  // 7) Validación de cliente + envío AJAX (sin recargar)
  function collectClientErrors() {
    const errs = [];

    // RUT
    if (rut) {
      const re = /^\d{7,8}-[\dK]$/;
      const val = (rut.value || '').trim().toUpperCase();
      if (!val || !re.test(val)) {
        errs.push('RUT inválido. Usa 7 u 8 dígitos, guion y DV (0–9 o K). SIN puntos. Ej: 7558592-6 o 21388713-0.');
      }
    }

    // Edad
    if (fechaNac && (!fechaNac.value || !isAdult(fechaNac.value))) {
      errs.push('Debes tener al menos 18 años para postular.');
    }

    // Teléfono internacional
    if (phone) {
      const val = (phone.value || '').trim();
      if (!val) {
        errs.push('El número de contacto es obligatorio.');
      } else if (!phoneRe.test(val)) {
        errs.push('El número debe contener solo dígitos y, opcionalmente, un “+” al inicio (máx. 15 caracteres).');
      }
    }

    // Licencia excluyente para Paletizador/a
    if (cargo?.value === 'Paletizador/a') {
      const lic = licencia?.value || '';
      if (lic !== 'Sí') {
        errs.push('Tener licencia es excluyente para el cargo Paletizador/a. Te invitamos a postular a otro cargo.');
      }
    }

    // Comentarios opcional: si viene, min 30
    if (comentarios) {
      const len = (comentarios.value || '').trim().length;
      if (len > 0 && len < 30) {
        errs.push('“Cuéntanos tu experiencia” debe tener al menos 30 caracteres si decides completarlo.');
      }
    }

    // CV opcional: si viene, validar tipo/tamaño
    const f = cvInput?.files?.[0];
    if (f) {
      const v = validateCvFile(f);
      if (!v.ok) errs.push(v.msg);
    }

    return errs;
  }

  async function sendAjax() {
    const data = new FormData(form);

    // IMPORTANTE: exigimos JSON; si el server responde HTML (redirect), NO es éxito
    const res = await fetch(endpoint, {
      method: 'POST',
      headers: {
        'X-CSRF-TOKEN': csrf,
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json',
      },
      body: data,
    });

    const contentType = res.headers.get('Content-Type') || '';
    const isJson = contentType.includes('application/json');
    const json = isJson ? await res.json() : null;

    // Éxito SOLO si es JSON y status OK
    if (res.ok && isJson) {
      const msg = (json && (json.message || json.msg)) || '¡Postulación enviada correctamente! ✅';
      // Reset visual sin recargar
      form.reset();
      setCvInfo(null);
      toggleLicencia();
      notify('success', [msg]);
      return;
    }

    // Si vino 422 con JSON, mostramos mensajes
    if (res.status === 422 && isJson && json && json.errors) {
      const messages = [];
      for (const k in json.errors) {
        if (Array.isArray(json.errors[k])) messages.push(...json.errors[k]);
      }
      notify('error', messages.length ? messages : ['Datos inválidos. Revisa los campos.']);
      return;
    }

    // Otros errores (HTML/redirect o 5xx)
    const fallbackMsg = (json && json.message) ? [json.message] : ['Ocurrió un error al enviar la postulación. Intenta nuevamente.'];
    notify('error', fallbackMsg);
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();

    // Validación rápida cliente
    const clientErrors = collectClientErrors();
    if (clientErrors.length) {
      notify('error', clientErrors);
      return;
    }

    try {
      setBusy(true);
      await sendAjax();
    } catch (err) {
      notify('error', ['No se pudo conectar con el servidor. Revisa tu conexión e intenta otra vez.']);
    } finally {
      setBusy(false);
    }
  });
})();
