@extends('layouts.app')
@section('titulo', 'Usuarios')
@include('accesos.estilos')

@section('contenido')
    <div class="tope"><h1>Usuarios</h1><a class="b" href="{{ route('usuarios.create') }}">Crear cuenta</a></div>
    @include('accesos.pestanas')
    @include('accesos.mensajes')

    <form method="GET" action="{{ route('usuarios.index') }}" class="campos accesos-filtros">
        <label>Buscar por nombre o usuario <input type="search" name="q" value="{{ $busqueda }}" maxlength="100"></label>
        <label>Estado
            <select name="estado">
                <option value="activas" @selected($estado === 'activas')>Activas</option>
                <option value="inactivas" @selected($estado === 'inactivas')>Inactivas</option>
                <option value="todas" @selected($estado === 'todas')>Todas</option>
            </select>
        </label>
        <button class="b claro">Buscar</button>
    </form>

    <div class="accesos-lista">
        @forelse($cuentas as $cuenta)
            <article class="accesos-item">
                <div><h2>{{ $cuenta->nombre }}</h2><p class="accesos-usuario">{{ $cuenta->usuario }}</p></div>
                <dl class="datos">
                    <dt>Rol</dt><dd>{{ $cuenta->rol->nombre }}</dd>
                    <dt>Empresas</dt><dd>{{ $cuenta->todas_las_empresas ? 'Todas' : ($cuenta->empresas->pluck('nombre')->implode(', ') ?: 'Sin empresas asignadas') }}</dd>
                    <dt>Estado</dt><dd>{{ $cuenta->activo ? 'Activa' : 'Inactiva' }}</dd>
                    <dt>Último ingreso</dt>
                    <dd>{{ $cuenta->ultimo_ingreso_at?->format('d/m/Y · H:i') ?? 'Sin ingresos' }}</dd>
                </dl>
                <div class="accesos-acciones">
                    <a class="b claro" href="{{ route('usuarios.edit', ['usuario' => $cuenta->usuario]) }}" aria-label="Editar a {{ $cuenta->nombre }}">Editar</a>
                    @if(!$cuenta->is(auth()->user()))
                        <form method="POST" action="{{ route('usuarios.estado') }}" @if($cuenta->activo) data-confirmar="¿Desactivar esta cuenta? La persona perderá el acceso." @endif>
                            @csrf
                            <input type="hidden" name="usuario" value="{{ $cuenta->usuario }}">
                            <input type="hidden" name="activo" value="{{ (int) ! $cuenta->activo }}">
                            <button class="b claro">{{ $cuenta->activo ? 'Desactivar' : 'Reactivar' }}</button>
                        </form>
                    @endif
                </div>
            </article>
        @empty
            <p>No hay cuentas para esta búsqueda.</p>
        @endforelse
    </div>
    @if($cuentas->hasPages())
        <nav class="accesos-acciones accesos-paginacion" aria-label="Páginas de cuentas">
            @if($cuentas->previousPageUrl())<a class="b claro" href="{{ $cuentas->previousPageUrl() }}">Anterior</a>@endif
            <span>Página {{ $cuentas->currentPage() }} de {{ $cuentas->lastPage() }}</span>
            @if($cuentas->nextPageUrl())<a class="b claro" href="{{ $cuentas->nextPageUrl() }}">Siguiente</a>@endif
        </nav>
    @endif
@endsection

@push('scripts')<x-script nombre="accesos"/>@endpush
