@extends('layouts.app')
@section('titulo', 'Más')
@section('clase', 'pagina-opciones')
@section('contenido')
<div class="tope"><h1>Más</h1></div>
<div class="gestion">
    <section>
        <h2>Gestión</h2>
        <a href="{{ route('cuenta') }}"><x-icono nombre="cuenta"/>Mi cuenta<x-icono nombre="despues"/></a>
        @can('turnos.ver')<a href="{{ route('configuracion.turnos.index') }}"><x-icono nombre="turnos"/>Turnos y empresas<x-icono nombre="despues"/></a>@endcan
        @can('administrar')<a href="{{ route('usuarios.index') }}"><x-icono nombre="personas"/>Usuarios y roles<x-icono nombre="despues"/></a>@endcan
    </section>
    <section>
        <h2>Sistema</h2>
        <a href="{{ route('ajustes') }}"><x-icono nombre="ajustes"/>Configuración<x-icono nombre="despues"/></a>
        @can('administrar')<a href="{{ route('ajustes.correo') }}"><x-icono nombre="historial"/>Correo de asistencia<x-icono nombre="despues"/></a>@endcan
        <a href="{{ route('respaldos.index') }}"><x-icono nombre="respaldos"/>Respaldos<x-icono nombre="despues"/></a>
        <a href="{{ route('actividad') }}"><x-icono nombre="actividad"/>Registro de actividad<x-icono nombre="despues"/></a>
        <a href="{{ route('ayuda') }}"><x-icono nombre="ayuda"/>Ayuda y primeros pasos<x-icono nombre="despues"/></a>
    </section>
    <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="b peligro">Cerrar sesión</button></form>
</div>
@endsection
