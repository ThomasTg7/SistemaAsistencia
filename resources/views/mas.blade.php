@extends('layouts.app')
@section('titulo', 'Más')
@section('contenido')
<div class="tope"><h1>Más</h1></div>
<div class="hoja-simple campos">
    <h2>Gestión</h2>
    <a class="b claro" href="{{ route('cuenta') }}">Mi cuenta</a>
    @can('turnos.ver')<a class="b claro" href="{{ route('configuracion.turnos.index') }}">Turnos y empresas</a>@endcan
    @can('administrar')<a class="b claro" href="{{ route('usuarios.index') }}">Usuarios y roles</a>@endcan
    <h2>Sistema</h2>
    <a class="b claro" href="{{ route('ajustes') }}">Configuración</a>
    <a class="b claro" href="{{ route('respaldos.index') }}">Respaldos</a>
    <a class="b claro" href="{{ route('actividad') }}">Registro de actividad</a>
    <a class="b claro" href="{{ route('ayuda') }}">Ayuda y primeros pasos</a>
    <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="b claro">Cerrar sesión</button></form>
</div>
@endsection
