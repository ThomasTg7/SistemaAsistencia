{{-- resources/views/trabaja.blade.php --}}
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>AGROPLUS R.M – Trabaja con nosotros</title>

  <!-- FAVICONS -->
  <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('img/logo.png') }}">
  <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('img/logo.png') }}">
  <link rel="icon" type="image/png" href="{{ asset('img/logo.png') }}">
  <meta name="theme-color" content="#0f6e1c">

  <!-- Tailwind via CDN -->
  <script src="https://cdn.tailwindcss.com"></script>
  <meta name="color-scheme" content="light" />
  <style>
    :root { --brand:#0f6e1c; --brand-ink:#0a3f11; --brand-soft:#e6f5e8; }
    html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, 'Open Sans', 'Helvetica Neue', sans-serif; }
    .brand-bg { background-color: var(--brand); }
    .brand-text { color: var(--brand-ink); }
    .brand-soft { background-color: var(--brand-soft); }
    .brand-ring:focus { outline: none; box-shadow: 0 0 0 3px rgba(15,110,28,.25); }
    .chip { border:1px solid rgba(15,110,28,.25); background: #f3fbf5; color: var(--brand-ink); }
    /* Oculta el input real para usar zona de arrastre */
    input[type="file"].sr-only { position: absolute; width:1px; height:1px; padding:0; margin:-1px; overflow:hidden; clip:rect(0,0,0,0); border:0; }
  </style>
</head>
<body class="min-h-screen bg-white text-gray-900">
  <!-- Header -->
  <header class="sticky top-0 z-20 border-b" style="background:var(--brand); border-color:rgba(15,110,28,.45)">
    <div class="mx-auto max-w-6xl px-4 py-3 flex items-center justify-between">
      <div class="flex items-center gap-4">
        <a href="{{ url('/') }}" class="flex items-center gap-4">
          <img
            src="{{ asset('img/logo.png') }}"
            alt="AGROPLUS R.M"
            class="h-14 w-14 rounded-xl object-contain shrink-0"
          />
          <span class="font-semibold tracking-tight text-white">AGROPLUS R.M</span>
        </a>
      </div>
    </div>
  </header>

  {{-- ===== MODAL ÚNICO (errores y notificaciones) ===== --}}
  @php
    $flashType = session('status') ? 'success' : (session('warning') ? 'warning' : (session('error') ? 'error' : null));
    $flashMessage = session('status') ?? session('warning') ?? session('error');
  @endphp

  <div
    id="app-modal"
    class="fixed inset-0 z-50 hidden"
    role="dialog"
    aria-modal="true"
    aria-labelledby="app-modal-title"
    data-has-errors="{{ $errors->any() ? '1' : '0' }}"
    data-has-flash="{{ $flashType ? '1' : '0' }}"
    data-flash-type="{{ $flashType ?? '' }}"
  >
    <!-- Fondo opaco -->
    <div class="absolute inset-0 bg-black/50"></div>

    <!-- Caja del modal -->
    <div class="relative mx-auto max-w-lg w-[92%] md:w-full mt-24 bg-white rounded-2xl shadow-xl border"
         style="border-color: rgba(15,110,28,.25)">
      <div id="app-modal-header" class="flex items-center justify-between px-6 py-4 border-b"
           style="border-color: rgba(15,110,28,.25)">
        <h3 id="app-modal-title" class="text-lg font-semibold" style="color:var(--brand-ink)">Mensaje</h3>
        <button id="app-modal-close" type="button"
                class="inline-flex items-center justify-center h-9 w-9 rounded-xl hover:bg-gray-100 focus:outline-none"
                aria-label="Cerrar">✕</button>
      </div>

      <div class="px-6 py-4 space-y-3">
        {{-- Lista de errores de servidor --}}
        @if ($errors->any())
          <script id="server-errors" type="application/json">
            {!! json_encode($errors->all(), JSON_UNESCAPED_UNICODE) !!}
          </script>
        @endif
        {{-- Flash (status / warning / error) --}}
        @if ($flashType)
          <script id="server-flash" type="application/json">
            {!! json_encode(['type' => $flashType, 'messages' => [(string) $flashMessage]], JSON_UNESCAPED_UNICODE) !!}
          </script>
        @endif

        {{-- Contenido dinámico del modal (cliente) --}}
        <ul id="app-modal-list" class="list-disc pl-5 text-sm text-gray-800 space-y-1"></ul>
      </div>

      <div class="px-6 py-4 border-t flex justify-end" style="border-color: rgba(15,110,28,.25)">
        <button id="app-modal-ok" type="button"
                class="rounded-2xl px-5 py-2.5 text-white hover:opacity-95 transition"
                style="background:var(--brand)">Entendido</button>
      </div>
    </div>
  </div>

  <!-- Hero / Intro general -->
  <section id="intro" class="mx-auto max-w-6xl px-4 py-16">
    <div class="grid md:grid-cols-2 gap-8 items-center">
      <div>
        <h1 class="text-4xl md:text-5xl font-semibold tracking-tight" style="color:var(--brand-ink)">Trabaja con nosotros</h1>
        <p class="mt-4 leading-relaxed brand-text">
          En <strong>AGROPLUS R.M</strong> buscamos personas responsables y con ganas de aprender. Ofrecemos transporte por puntos clave, alimentación según turno e implementos de seguridad. ¡Súmate y crece con nosotros!
        </p>
        <div class="mt-6 flex flex-wrap items-center gap-3 text-sm">
          <span class="inline-flex items-center rounded-full px-3 py-1 chip">Transporte incluido</span>
          <span class="inline-flex items-center rounded-full px-3 py-1 chip">Almuerzo o cena</span>
          <span class="inline-flex items-center rounded-full px-3 py-1 chip">EPP completos</span>
        </div>
      </div>

      <div class="relative">
        <div id="hero-carousel"
             class="relative aspect-[4/3] w-full overflow-hidden rounded-2xl border brand-soft"
             style="border-color: rgba(15,110,28,.25)">
          {{-- Las imágenes; el orden se baraja por JS --}}
          <img src="{{ asset('img/imagen-1.jpg') }}" alt="Trabajo en equipo"
               class="carousel-img absolute inset-0 h-full w-full object-cover opacity-0 transition-opacity duration-700 ease-in-out"
               loading="eager" decoding="async">
          <img src="{{ asset('img/imagen-2.jpg') }}" alt="Proceso de packing"
               class="carousel-img absolute inset-0 h-full w-full object-cover opacity-0 transition-opacity duration-700 ease-in-out"
               loading="lazy" decoding="async">
          <img src="{{ asset('img/imagen-3.jpg') }}" alt="Paletizado en bodega"
               class="carousel-img absolute inset-0 h-full w-full object-cover opacity-0 transition-opacity duration-700 ease-in-out"
               loading="lazy" decoding="async">

          {{-- degradado sutil opcional para contraste --}}
          <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-black/10 to-transparent"></div>
          {{-- Los puntitos se generan en JS --}}
        </div>

        {{-- Cuadrado decorativo existente --}}
        <div class="absolute -bottom-4 -right-4 h-20 w-20 rounded-2xl" style="background:#cfead4"></div>
      </div>
    </div>
  </section>

  <!-- Cargos disponibles -->
  <section id="cargos" class="mx-auto max-w-6xl px-4">
    <h2 class="text-2xl font-semibold" style="color:var(--brand-ink)">Cargos disponibles</h2>

    <div class="mt-6 grid md:grid-cols-2 gap-6">
      <!-- Operario/a de Packing -->
      <article class="rounded-3xl border bg-white shadow-sm p-6 md:p-8" style="border-color: rgba(15,110,28,.25)">
        <div class="flex items-start justify-between gap-4">
          <div>
            <h3 class="text-xl font-semibold" style="color:var(--brand-ink)">Operario/a de Packing</h3>
            <p class="mt-1 text-sm brand-text opacity-90 max-w-prose">Trabajo en línea de empaque y clasificación. Ambiente colaborativo y foco en calidad.</p>
          </div>
          <a href="#postulacion" data-role="Packing" class="rounded-2xl px-4 py-2 text-white hover:opacity-90 transition" style="background:var(--brand)">Postular</a>
        </div>
        <ul class="mt-4 text-sm grid gap-2 text-gray-700 list-disc pl-5">
          <li>Disponibilidad para turnos Día/Noche.</li>
          <li>Trabajo en equipo y orientación al detalle.</li>
        </ul>
      </article>

      <!-- Paletizador/a -->
      <article class="rounded-3xl border bg-white shadow-sm p-6 md:p-8" style="border-color: rgba(15,110,28,.25)">
        <div class="flex items-start justify-between gap-4">
          <div>
            <h3 class="text-xl font-semibold" style="color:var(--brand-ink)">Paletizador/a</h3>
            <p class="mt-1 text-sm brand-text opacity-90 max-w-prose">Armado y estiba de pallets, resguardo de orden y seguridad. Requiere buena condición física.</p>
          </div>
          <a href="#postulacion" data-role="Paletizador" class="rounded-2xl px-4 py-2 text-white hover:opacity-90 transition" style="background:var(--brand)">Postular</a>
        </div>
        <ul class="mt-4 text-sm grid gap-2 text-gray-700 list-disc pl-5">
          <li>Disponibilidad para turnos Día/Noche.</li>
          <li>Se solicitará respuesta sobre licencia de conducir.</li>
        </ul>
      </article>
    </div>
  </section>

  <!-- Formulario reutilizable -->
  <section id="postulacion" class="mx-auto max-w-6xl px-4 mt-16">
    <div class="rounded-3xl border bg-white shadow-sm overflow-hidden" style="border-color: rgba(15,110,28,.25)">
      <div class="p-6 md:p-10 border-b" style="border-color: rgba(15,110,28,.25)">
        <h2 class="text-2xl font-semibold" style="color:var(--brand-ink)">Postulación</h2>
        <p class="mt-2 brand-text">Complete sus datos. La información solicitada es obligatoria responderla salvo se le indique en contrario. El formulario se ajusta automáticamente según el cargo seleccionado.</p>
      </div>

      <form id="apply-form" class="p-6 md:p-10 grid gap-6" method="POST" action="{{ route('postulaciones.store') }}" enctype="multipart/form-data" novalidate>
        @csrf

        <!-- Cargo seleccionado -->
        <div class="grid md:grid-cols-4 gap-6">
          <div class="md:col-span-2">
            <label class="block text-sm font-medium brand-text">Cargo a postular</label>
            <select required name="cargo" id="cargo" class="mt-2 w-full rounded-xl border px-4 py-2.5 brand-ring" style="border-color: rgba(15,110,28,.35)">
              <option value="">Selecciona…</option>
              <option value="Operario/a de Packing" {{ old('cargo')=='Operario/a de Packing' ? 'selected' : '' }}>Operario/a de Packing</option>
              <option value="Paletizador/a" {{ old('cargo')=='Paletizador/a' ? 'selected' : '' }}>Paletizador/a</option>
            </select>
          </div>

          <div>
            <label class="block text-sm font-medium brand-text">¿Has trabajado con nosotros?</label>
            <select required name="trabajo_con_nosotros" id="trabajo_con_nosotros" class="mt-2 w-full rounded-xl border px-4 py-2.5 brand-ring" style="border-color: rgba(15,110,28,.35)">
              <option value="">Selecciona…</option>
              <option value="1" {{ old('trabajo_con_nosotros')==='1' ? 'selected' : '' }}>Sí</option>
              <option value="0" {{ old('trabajo_con_nosotros')==='0' ? 'selected' : '' }}>No</option>
            </select>
          </div>

          <div id="licencia-wrap" class="{{ old('cargo')=='Paletizador/a' ? '' : 'hidden' }}">
            <label class="block text-sm font-medium brand-text">¿Tienes licencia de conducir?</label>
            <select name="licencia" id="licencia" class="mt-2 w-full rounded-xl border px-4 py-2.5 brand-ring" style="border-color: rgba(15,110,28,.35)">
              <option value="">Selecciona…</option>
              <option value="Sí" {{ old('licencia')=='Sí' ? 'selected' : '' }}>Sí</option>
              <option value="No" {{ old('licencia')=='No' ? 'selected' : '' }}>No</option>
            </select>
          </div>
        </div>

        <!-- Identificación -->
        <div class="grid md:grid-cols-2 gap-6">
          <div>
            <label class="block text-sm font-medium brand-text">Nombres</label>
            <input required type="text" name="nombres" id="nombres" value="{{ old('nombres') }}" class="mt-2 w-full rounded-xl border px-4 py-2.5 brand-ring" style="border-color: rgba(15,110,28,.35)" placeholder="Tus nombres" />
          </div>
          <div>
            <label class="block text-sm font-medium brand-text">Apellidos</label>
            <input required type="text" name="apellidos" id="apellidos" value="{{ old('apellidos') }}" class="mt-2 w-full rounded-xl border px-4 py-2.5 brand-ring" style="border-color: rgba(15,110,28,.35)" placeholder="Tus apellidos" />
          </div>
        </div>

        <div class="grid md:grid-cols-3 gap-6">
          <div>
            <label class="block text-sm font-medium brand-text">RUT</label>
            <input
              required
              type="text"
              name="rut"
              id="rut"
              value="{{ old('rut') }}"
              inputmode="text"
              minlength="9"
              maxlength="11"
              pattern="^\d{7,8}-[\dK]$"
              title="Ingresa tu RUT SIN puntos y CON guion. Ejemplos válidos: 7558592-6, 21388713-0"
              class="mt-2 w-full rounded-xl border px-4 py-2.5 brand-ring tracking-wider"
              style="border-color: rgba(15,110,28,.35)"
              placeholder="Ej: 21388713-0 (SIN puntos, CON guion)"
            />
            <p class="text-xs text-gray-600 mt-1">Formato: 7 u 8 dígitos, un guion y dígito verificador (0–9 o K). SIN puntos.</p>
          </div>
          <div>
            <label class="block text-sm font-medium brand-text">Fecha de nacimiento</label>
            <input
              required
              type="date"
              name="fecha_nacimiento"
              id="fecha_nacimiento"
              value="{{ old('fecha_nacimiento') }}"
              class="mt-2 w-full rounded-xl border px-4 py-2.5 brand-ring"
              style="border-color: rgba(15,110,28,.35)"
            />
            <p class="text-xs text-gray-600 mt-1">Debes tener al menos 18 años para postular.</p>
          </div>
          <div>
            <label class="block text-sm font-medium brand-text">Preferencia de turno</label>
            <select required name="preferencia_turno" id="preferencia_turno" class="mt-2 w-full rounded-xl border px-4 py-2.5 brand-ring" style="border-color: rgba(15,110,28,.35)">
              <option value="">Selecciona…</option>
              <option value="Día" {{ old('preferencia_turno')=='Día' ? 'selected' : '' }}>Día</option>
              <option value="Noche" {{ old('preferencia_turno')=='Noche' ? 'selected' : '' }}>Noche</option>
              <option value="Ambos" {{ old('preferencia_turno')=='Ambos' ? 'selected' : '' }}>Ambos</option>
            </select>
          </div>
        </div>

        <!-- Residencia y contacto -->
        <div class="grid md:grid-cols-3 gap-6">
          <div>
            <label class="block text-sm font-medium brand-text">Lugar de residencia</label>
            <select required name="ciudad_residencia" id="ciudad_residencia" class="mt-2 w-full rounded-xl border px-4 py-2.5 brand-ring" style="border-color: rgba(15,110,28,.35)">
              @php
                $ciudades = ['Rancagua','Graneros','Rengo','Coltauco','Machalí','San Fernando','Doñihue','Mostazal','Requínoa','Quinta de Tilcoco','San Vicente de Tagua Tagua','Peumo','Las Cabras','Otra'];
              @endphp
              <option value="">Selecciona…</option>
              @foreach ($ciudades as $c)
                <option value="{{ $c }}" {{ old('ciudad_residencia')==$c ? 'selected' : '' }}>{{ $c }}</option>
              @endforeach
            </select>
          </div>
          <div>
            <label class="block text-sm font-medium brand-text">Dirección (calle y número)</label>
            <input required type="text" name="direccion" id="direccion" value="{{ old('direccion') }}" class="mt-2 w-full rounded-xl border px-4 py-2.5 brand-ring" style="border-color: rgba(15,110,28,.35)" placeholder="Ej: Av. Principal 1234" />
          </div>
          <div>
            <label class="block text-sm font-medium brand-text">Número de contacto</label>
            <input
              required
              type="tel"
              name="numero_contacto"
              id="numero_contacto"
              value="{{ old('numero_contacto') }}"
              inputmode="tel"
              maxlength="15"
              pattern="^(?:\+\d{1,14}|\d{1,15})$"
              title="Solo números; opcionalmente un “+” al inicio. Máximo 15 caracteres."
              class="mt-2 w-full rounded-xl border px-4 py-2.5 brand-ring"
              style="border-color: rgba(15,110,28,.35)"
              placeholder="+56912345678"
            />
          </div>
        </div>

        <div class="grid md:grid-cols-3 gap-6">
          <div>
            <label class="block text-sm font-medium brand-text">Correo electrónico <span class="opacity-70">(opcional)</span></label>
            <input type="email" name="correo_electronico" id="correo_electronico" value="{{ old('correo_electronico') }}" class="mt-2 w-full rounded-xl border px-4 py-2.5 brand-ring" style="border-color: rgba(15,110,28,.35)" placeholder="tu@email.com" />
          </div>
          <div>
            <label class="block text-sm font-medium brand-text">Nacionalidad</label>
            <select required name="nacionalidad" id="nacionalidad" class="mt-2 w-full rounded-xl border px-4 py-2.5 brand-ring" style="border-color: rgba(15,110,28,.35)">
              <option value="">Selecciona…</option>
              <option value="Chileno/a" {{ old('nacionalidad')=='Chileno/a' ? 'selected' : '' }}>Chileno/a</option>
              <option value="Extranjero/a" {{ old('nacionalidad')=='Extranjero/a' ? 'selected' : '' }}>Extranjero/a</option>
            </select>
          </div>
          <div>
            <label class="block text-sm font-medium brand-text">Sistema de salud</label>
            <select required name="sistema_salud" id="sistema_salud" class="mt-2 w-full rounded-xl border px-4 py-2.5 brand-ring" style="border-color: rgba(15,110,28,.35)">
              <option value="">Selecciona…</option>
              <option value="FONASA" {{ old('sistema_salud')=='FONASA' ? 'selected' : '' }}>FONASA</option>
              <option value="ISAPRE" {{ old('sistema_salud')=='ISAPRE' ? 'selected' : '' }}>ISAPRE</option>
            </select>
          </div>
        </div>

        <!-- AFP / Calzado / Talla -->
        <div class="grid md:grid-cols-3 gap-6">
          <div>
            <label class="block text-sm font-medium brand-text">AFP</label>
            <select required name="afp" id="afp" class="mt-2 w-full rounded-xl border px-4 py-2.5 brand-ring" style="border-color: rgba(15,110,28,.35)">
              @php
                $afps = ['Capital','Cuprum','Habitat','Modelo','PlanVital','Provida','UNO','No afiliado/a'];
              @endphp
              <option value="">Selecciona…</option>
              @foreach ($afps as $a)
                <option value="{{ $a }}" {{ old('afp')==$a ? 'selected' : '' }}>{{ $a }}</option>
              @endforeach
            </select>
          </div>
          <div>
            <label class="block text-sm font-medium brand-text">N° de calzado</label>
            <input required type="text" name="numero_calzado" id="numero_calzado" value="{{ old('numero_calzado') }}" inputmode="numeric" pattern="[0-9]{1,2}" class="mt-2 w-full rounded-xl border px-4 py-2.5 brand-ring" style="border-color: rgba(15,110,28,.35)" placeholder="Ej: 40" />
          </div>
          <div>
            <label class="block text-sm font-medium brand-text">Talla de ropa</label>
            <select required name="talla_ropa" id="talla_ropa" class="mt-2 w-full rounded-xl border px-4 py-2.5 brand-ring" style="border-color: rgba(15,110,28,.35)">
              @php $tallas = ['XS','S','M','L','XL','XXL']; @endphp
              <option value="">Selecciona…</option>
              @foreach ($tallas as $t)
                <option value="{{ $t }}" {{ old('talla_ropa')==$t ? 'selected' : '' }}>{{ $t }}</option>
              @endforeach
            </select>
          </div>
        </div>

        <!-- Mensaje / Experiencia (opcional) + CV (opcional) -->
        <div class="flex flex-col md:flex-row gap-6">
          <div class="flex-1">
            <label class="block text-sm font-medium brand-text">Cuéntanos tu experiencia <span class="opacity-70">(opcional, mínimo 30 caracteres si escribes)</span></label>
            <textarea name="comentarios" id="comentarios" rows="6" class="mt-2 w-full rounded-xl border px-4 py-3 brand-ring" style="border-color: rgba(15,110,28,.35)" placeholder="Describe brevemente tu experiencia laboral, habilidades o motivación.">{{ old('comentarios') }}</textarea>
            <p id="minlen-help" class="text-xs text-gray-600 mt-1">Si escribes, deben ser al menos 30 caracteres.</p>
          </div>
          <div class="w-full md:w-[28rem] max-w-full">
            <label class="block text-sm font-medium brand-text">Sube tu CV (PDF o Word) <span class="opacity-70">(opcional, máx. 10 MB)</span></label>
            <input id="cv-input" type="file" name="cv" accept=".pdf,.doc,.docx" class="sr-only" />
            <div id="cv-drop" class="mt-2 flex flex-col items-center justify-center gap-3 rounded-2xl border-2 border-dashed px-4 py-8 text-gray-800 cursor-pointer transition" style="border-color: rgba(15,110,28,.35); background: #f4fbf6">
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="w-8 h-8 opacity-80">
                <path d="M12 16.5l4.5-4.5h-3V3h-3v9H7.5L12 16.5z"/>
                <path d="M19 18H5v-4H3v6h18v-6h-2v4z"/>
              </svg>
              <div class="text-center">
                <p class="text-sm font-medium">Arrastra y suelta tu archivo aquí</p>
                <p class="text-xs opacity-80">o haz clic para seleccionar (PDF/DOC/DOCX, máx. 10 MB)</p>
              </div>
              <div id="cv-file-info" class="text-xs mt-2 opacity-80"></div>
            </div>
          </div>
        </div>

        <div class="flex items-center justify-between gap-4">
          <p class="text-sm text-gray-600">Al enviar aceptas nuestra política de privacidad.</p>
          <button type="submit" class="rounded-2xl px-6 py-2.5 text-white hover:opacity-95 transition" style="background:var(--brand)">Enviar postulación</button>
        </div>
      </form>
    </div>
  </section>

  <!-- Footer -->
  <footer class="mt-24 border-t" style="border-color: rgba(15,110,28,.25)">
    <div class="mx-auto max-w-6xl px-4 py-8 text-sm brand-text flex items-center justify-between">
      <span>© <span id="year"></span> AGROPLUS R.M</span>
      <span class="opacity-75">RSE · Privacidad</span>
    </div>
  </footer>

  {{-- Scripts separados --}}
  <script src="{{ asset('js/modal.js') }}"></script>
  <script src="{{ asset('js/ui.js') }}"></script>
  <script src="{{ asset('js/form.js') }}"></script>
  <script src="{{ asset('js/carousel.js') }}"></script>
</body>
</html>
