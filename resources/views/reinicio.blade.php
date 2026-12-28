@extends('layouts.app')
@section('titulo', 'Revisar borrado')
@include('accesos.estilos')

@section('contenido')
<div class="accesos-pagina revision-borrado">
    <div class="tope"><h1>Revisar borrado</h1></div>
    @include('accesos.mensajes')
    <section class="accesos-panel campos" aria-labelledby="alcance">
        <h2 id="alcance">{{ $titulo }}</h2>
        <p>Se eliminarán estos registros de todas las empresas, sin límite de fecha.</p>
        <dl class="datos">
            @foreach($tablas as $tabla => $nombre)
                <dt>{{ $nombre }}</dt><dd>{{ number_format($cantidades[$tabla], 0, ',', '.') }}</dd>
            @endforeach
        </dl>
        @if($alcance === 'operacion')
            <p>Las cuentas con acceso limitado necesitarán nuevas asignaciones cuando crees las empresas.</p>
        @endif
        <p class="suave">Se conservan cuentas, roles, configuración, respaldos y registro de actividad.</p>
        @if(array_sum($cantidades) > 0)
            <p class="alerta">El borrado es permanente. No se crea una copia automática.</p>
            <a href="{{ route('respaldos.index') }}">Ir a Respaldos antes de borrar</a>
            <form class="campos" method="POST" action="{{ route('ajustes.borrar') }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $token }}">
                <label>Escribe BORRAR para confirmar
                    <input name="confirmacion" required pattern="BORRAR" autocomplete="off" spellcheck="false">
                </label>
                <label>Contraseña actual
                    <input type="password" name="current_password" required autocomplete="current-password">
                </label>
                <div class="accesos-pie-form">
                    <button class="b peligro" type="submit">Borrar definitivamente</button>
                    <a class="b claro" href="{{ route('ajustes') }}">Cancelar</a>
                </div>
            </form>
        @else
            <p>No hay datos que borrar con esta opción.</p>
            <a href="{{ route('ajustes') }}">Volver a Configuración</a>
        @endif
    </section>
</div>
@endsection
