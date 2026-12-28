@extends('layouts.app')
@section('titulo', 'Entregar acceso')
@include('accesos.estilos')

@section('clase', 'pagina-perfil')
@section('contenido')
    <div class="tope"><h1>Entregar acceso</h1></div>
    <div class="hoja-simple accesos-hoja">
        <section class="campos">
            <h2>{{ $cuenta->nombre }}</h2>
            <dl class="datos">
                <dt>Usuario</dt><dd>{{ $cuenta->usuario }}</dd>
                <dt>Clave temporal</dt><dd><code class="accesos-clave" id="accesos-clave">{{ $clave }}</code></dd>
            </dl>
            <p>Entrega esta clave directamente a la persona. Solo aparece en esta pantalla y sirve para un único ingreso durante las próximas {{ \App\Support\AccesoCuenta::HORAS_CLAVE_TEMPORAL }} horas.</p>
            <div class="accesos-acciones">
                <button type="button" class="b claro" data-copiar-clave hidden>Copiar clave</button>
                <span data-notificar-copia role="status"></span>
                <a class="b" href="{{ route('usuarios.index') }}">Volver a Cuentas</a>
            </div>
        </section>
    </div>
@endsection

@push('scripts')<x-script nombre="accesos"/>@endpush
