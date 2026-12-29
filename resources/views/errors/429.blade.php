@php($espera = (int) ($exception->getHeaders()['Retry-After'] ?? 0))
@include('errors.pagina', [
    'titulo' => 'Demasiados intentos',
    'texto' => ($espera > 0 ? "Espera $espera ".($espera === 1 ? 'segundo' : 'segundos') : 'Espera un momento').' y vuelve a intentarlo.',
])
