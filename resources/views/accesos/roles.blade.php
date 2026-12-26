@extends('layouts.app')
@section('titulo', 'Roles y permisos')
@include('accesos.estilos')

@section('contenido')
    <div class="tope"><h1>Usuarios</h1><a class="b" href="{{ route('roles.create') }}">Crear rol desde cero</a></div>
    @include('accesos.pestanas')
    @include('accesos.mensajes')
    <div class="accesos-lista">
        @foreach($roles as $rol)
            <article class="accesos-item">
                <div>
                    <h2>{{ $rol->nombre }}</h2>
                    @if($rol->descripcion)<p>{{ $rol->descripcion }}</p>@endif
                </div>
                <p>{{ $rol->usuarios_count }} {{ Str::plural('cuenta', $rol->usuarios_count) }} · {{ $rol->de_sistema ? 'Protegido' : 'Personalizado' }}</p>
                <div class="accesos-acciones">
                    <a class="b claro" href="{{ route('roles.edit', $rol) }}">{{ $rol->de_sistema ? 'Consultar permisos' : 'Editar' }}</a>
                    <a class="b claro" href="{{ route('roles.create', ['duplicar' => $rol->id]) }}">Duplicar rol</a>
                </div>
            </article>
        @endforeach
    </div>
@endsection
