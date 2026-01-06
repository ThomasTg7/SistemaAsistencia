// carousel.js — Carrusel robusto: 1:1, orden aleatorio, fade suave, 5s por slide
(() => {
  const root = document.getElementById('hero-carousel');
  if (!root) return;

  const slides = Array.from(root.querySelectorAll('.carousel-img'));
  if (slides.length === 0) return;

  // Ajustes
  const INTERVAL_MS = 5000; // tiempo por slide
  const FADE_MS = 900;      // duración del fade
  let current = 0;
  let timerId = null;
  let paused = false;

  // Barajar DOM (orden aleatorio por carga)
  const shuffled = slides.slice().sort(() => Math.random() - 0.5);
  shuffled.forEach(s => root.appendChild(s));

  // Preparar transiciones y accesibilidad
  shuffled.forEach((img, idx) => {
    img.classList.add('transition-opacity', 'ease-in-out');
    img.style.transitionDuration = `${FADE_MS}ms`;
    img.style.willChange = 'opacity';
    img.setAttribute('aria-hidden', 'true');
    img.style.opacity = '0';
  });

  // Mostrar la primera
  function show(idx) {
    shuffled.forEach((img, i) => {
      const active = i === idx;
      img.setAttribute('aria-hidden', active ? 'false' : 'true');
      img.classList.toggle('opacity-0', !active);
      img.classList.toggle('opacity-100', active);
      img.style.opacity = active ? '1' : '0';
    });
    current = idx;
    updateDots();
  }

  // Puntos indicadores
  const dotsWrap = document.createElement('div');
  dotsWrap.className = 'absolute bottom-3 left-1/2 -translate-x-1/2 flex gap-2';
  const dots = shuffled.map((_, i) => {
    const dot = document.createElement('button');
    dot.type = 'button';
    dot.className = 'h-2.5 w-2.5 rounded-full bg-white/85 shadow transition-all';
    dot.style.transform = 'scale(1)';
    dot.setAttribute('aria-label', `Ir a imagen ${i + 1}`);
    dot.addEventListener('click', () => {
      stop();
      go(i, true);
      start(); // reinicia tras interacción
    });
    dotsWrap.appendChild(dot);
    return dot;
  });
  root.appendChild(dotsWrap);

  function updateDots() {
    dots.forEach((d, di) => {
      d.style.opacity = di === current ? '1' : '0.6';
      d.style.transform = di === current ? 'scale(1.2)' : 'scale(1)';
    });
  }

  function go(nextIndex, user = false) {
    if (nextIndex === current) return;
    show(nextIndex);
  }

  function next() {
    const n = (current + 1) % shuffled.length;
    go(n);
  }

  function schedule() {
    if (paused || timerId) return;
    timerId = setTimeout(() => {
      timerId = null;
      next();
      schedule();
    }, INTERVAL_MS);
  }

  function start() {
    if (!paused && !timerId) schedule();
  }

  function stop() {
    if (timerId) {
      clearTimeout(timerId);
      timerId = null;
    }
  }

  // Pausa en hover
  root.addEventListener('mouseenter', () => { paused = true; stop(); });
  root.addEventListener('mouseleave', () => { paused = false; start(); });

  // Pausa si el tab está oculto (ahorra recursos y evita “salto rápido” al volver)
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) { paused = true; stop(); }
    else { paused = false; start(); }
  });

  // Mostrar primera tras un frame para que Tailwind aplique estilos
  requestAnimationFrame(() => {
    show(0);
    start();
  });
})();
