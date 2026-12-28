@if(session('estado'))
    <p class="accesos-estado" role="status">{{ session('estado') }}</p>
@endif
@if($errors->any())
    <ul class="error accesos-errores" role="alert">
        @foreach($errors->all() as $mensaje)
            <li>{{ $mensaje }}</li>
        @endforeach
    </ul>
@endif
