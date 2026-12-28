@extends('layouts.app')
@section('titulo', 'Roles y permisos')
@include('accesos.estilos')

@section('contenido')
<div class="accesos-pagina">
    <div class="tope"><h1>Roles y permisos</h1><a class="b" href="{{ route('roles.create') }}">Crear rol desde cero</a></div>
    @include('accesos.pestanas')
    @include('accesos.mensajes')
    <div class="accesos-cuadricula accesos-roles">
        @foreach($roles as $rol)
            <article class="accesos-panel accesos-rol">
                <div class="accesos-encabezado-rol">
                    <h2>{{ $rol->nombre }}</h2>
                    <span @class(['accesos-distintivo', 'accesos-distintivo-activo' => $rol->de_sistema])>{{ $rol->de_sistema ? 'Protegido' : 'Personalizado' }}</span>
                </div>
                @if($rol->descripcion)<p>{{ $rol->descripcion }}</p>@endif
                <p class="suave">{{ $rol->usuarios_count }} {{ Str::plural('cuenta', $rol->usuarios_count) }}</p>
                <div class="accesos-acciones">
                    <a class="b claro" href="{{ route('roles.edit', $rol) }}">{{ $rol->de_sistema ? 'Consultar permisos' : 'Editar' }}</a>
                    <a class="b claro" href="{{ route('roles.create', ['duplicar' => $rol->id]) }}">Duplicar rol</a>
                </div>
            </article>
        @endforeach
    </div>
</div>
@endsection
