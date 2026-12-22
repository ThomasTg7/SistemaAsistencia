{{-- Con versión, para que un teléfono no siga usando el archivo anterior. --}}
@props(['nombre'])
<script src="{{ asset("js/$nombre.js") }}?v={{ filemtime(base_path("public/js/$nombre.js")) }}"></script>
