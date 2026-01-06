// modal.js — Modal único para errores (server/cliente) y notificaciones (status/warning/error)
(() => {
  const modal = document.getElementById('app-modal');
  if (!modal) return;

  const header = document.getElementById('app-modal-header');
  const titleEl = document.getElementById('app-modal-title');
  const listEl = document.getElementById('app-modal-list');
  const btnOk = document.getElementById('app-modal-ok');
  const btnClose = document.getElementById('app-modal-close');

  const hasErrors = modal.dataset.hasErrors === '1';
  const hasFlash = modal.dataset.hasFlash === '1';

  let scrollYBefore = 0;

  function setAppearance(type = 'info') {
    const palette = {
      success: { title: 'Operación exitosa', color: 'var(--brand-ink)', bar: 'rgba(15,110,28,.25)' },
      error:   { title: 'Revisa estos puntos', color: '#b91c1c', bar: '#fecaca' },
      warning: { title: 'Atención', color: '#b45309', bar: '#fde68a' },
      info:    { title: 'Mensaje', color: 'var(--brand-ink)', bar: 'rgba(15,110,28,.25)' },
    };
    const p = palette[type] || palette.info;
    titleEl.textContent = p.title;
    header.style.borderColor = p.bar;
    titleEl.style.color = p.color;
  }

  function fillList(messages = []) {
    listEl.innerHTML = '';
    (messages || []).forEach(msg => {
      const li = document.createElement('li');
      li.textContent = String(msg);
      listEl.appendChild(li);
    });
  }

  function lockScroll() {
    scrollYBefore = window.scrollY || window.pageYOffset;
    document.body.style.position = 'fixed';
    document.body.style.top = `-${scrollYBefore}px`;
    document.body.style.left = '0';
    document.body.style.right = '0';
    document.body.style.width = '100%';
  }

  function unlockScroll() {
    const y = scrollYBefore;
    document.body.style.position = '';
    document.body.style.top = '';
    document.body.style.left = '';
    document.body.style.right = '';
    document.body.style.width = '';
    document.body.style.overflow = '';
    window.scrollTo(0, y);
  }

  function onEsc(e){ if (e.key === 'Escape') close(); }

  function open(type = 'info', messages = []) {
    setAppearance(type);
    fillList(messages);
    lockScroll();
    modal.classList.remove('hidden');
    btnOk?.focus();
    document.addEventListener('keydown', onEsc);
  }

  function close() {
    modal.classList.add('hidden');
    document.removeEventListener('keydown', onEsc);
    unlockScroll();
  }

  btnOk?.addEventListener('click', close);
  btnClose?.addEventListener('click', close);

  // Evita abrir modal automáticamente al volver con "atrás/adelante" (BFCache)
  let cameFromBFCache = false;
  window.addEventListener('pageshow', (e) => {
    if (e.persisted) cameFromBFCache = true;
  });
  const nav = performance.getEntriesByType?.('navigation')?.[0];
  const isBackForward = nav && nav.type === 'back_forward';

  // Abrir automáticamente si el servidor mandó errores/flash y NO venimos de back/forward
  let opened = false;
  if (!cameFromBFCache && !isBackForward) {
    if (hasErrors) {
      try {
        const el = document.getElementById('server-errors');
        const errors = el ? JSON.parse(el.textContent) : [];
        if (errors && errors.length) {
          open('error', errors);
          opened = true;
        }
      } catch (e) {}
    }
    if (!opened && hasFlash) {
      try {
        const el = document.getElementById('server-flash');
        const payload = el ? JSON.parse(el.textContent) : null;
        if (payload && payload.messages?.length) {
          open(payload.type || 'info', payload.messages);
        }
      } catch (e) {}
    }
  }

  // API pública
  window.AGROPLUS = window.AGROPLUS || {};
  window.AGROPLUS.notify = (type = 'info', messages = []) => open(type, messages);

  // Compat con llamadas antiguas
  window.AGROPLUS.openErrorModal = (messages = []) => open('error', messages);
})();
