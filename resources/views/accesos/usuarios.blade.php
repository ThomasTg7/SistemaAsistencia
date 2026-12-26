@extends('layouts.app')
@section('titulo', 'Usuarios')
@include('accesos.estilos')

@section('contenido')
<div class="accesos-pagina">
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

    @if($cuentas->isEmpty())
        <p class="accesos-panel suave">No hay cuentas para esta búsqueda.</p>
    @else
        <table class="accesos-tabla" role="table" aria-label="Cuentas de usuario">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">Cuenta</th>
                    <th scope="col" role="columnheader">Rol</th>
                    <th scope="col" role="columnheader">Empresas</th>
                    <th scope="col" role="columnheader">Estado</th>
                    <th scope="col" role="columnheader">Último ingreso</th>
                    <th scope="col" role="columnheader">Acciones</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @foreach($cuentas as $cuenta)
                    @php($ultimoIngreso = $cuenta->ultimo_ingreso_at?->setTimezone('America/Santiago'))
                    <tr role="row">
                        <th scope="row" role="rowheader" class="accesos-identidad">
                            <strong>{{ $cuenta->nombre }}</strong>
                            <span class="suave">{{ $cuenta->usuario }}</span>
                        </th>
                        <td role="cell"><span class="accesos-etiqueta-movil" aria-hidden="true">Rol</span>{{ $cuenta->rol->nombre }}</td>
                        <td role="cell"><span class="accesos-etiqueta-movil" aria-hidden="true">Empresas</span>{{ $cuenta->todas_las_empresas ? 'Todas' : ($cuenta->empresas->pluck('nombre')->implode(', ') ?: 'Sin empresas asignadas') }}</td>
                        <td role="cell">
                            <span class="accesos-etiqueta-movil" aria-hidden="true">Estado</span>
                            <span @class(['accesos-distintivo', 'accesos-distintivo-activo' => $cuenta->activo])>{{ $cuenta->activo ? 'Activa' : 'Inactiva' }}</span>
                        </td>
                        <td role="cell">
                            <span class="accesos-etiqueta-movil" aria-hidden="true">Último ingreso</span>
                            @if($ultimoIngreso)
                                <time datetime="{{ $ultimoIngreso->toAtomString() }}">{{ $ultimoIngreso->format('d/m/Y · H:i') }}</time>
                            @else
                                <span class="suave">Sin ingresos</span>
                            @endif
                        </td>
                        <td role="cell" class="accesos-celda-acciones">
                            <div class="accesos-acciones">
                                <a class="b claro" href="{{ route('usuarios.edit', ['usuario' => $cuenta->usuario]) }}" aria-label="Editar a {{ $cuenta->nombre }}">Editar</a>
                                @if(!$cuenta->is(auth()->user()))
                                    <form method="POST" action="{{ route('usuarios.estado') }}" @if($cuenta->activo) data-confirmar="¿Desactivar esta cuenta? La persona perderá el acceso." @endif>
                                        @csrf
                                        <input type="hidden" name="usuario" value="{{ $cuenta->usuario }}">
                                        <input type="hidden" name="activo" value="{{ (int) ! $cuenta->activo }}">
                                        <button class="b claro" aria-label="{{ $cuenta->activo ? 'Desactivar' : 'Reactivar' }} a {{ $cuenta->nombre }}">{{ $cuenta->activo ? 'Desactivar' : 'Reactivar' }}</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
    @if($cuentas->hasPages())
        <nav class="accesos-acciones accesos-paginacion" aria-label="Páginas de cuentas">
            @if($cuentas->previousPageUrl())<a class="b claro" href="{{ $cuentas->previousPageUrl() }}">Anterior</a>@endif
            <span>Página {{ $cuentas->currentPage() }} de {{ $cuentas->lastPage() }}</span>
            @if($cuentas->nextPageUrl())<a class="b claro" href="{{ $cuentas->nextPageUrl() }}">Siguiente</a>@endif
        </nav>
    @endif
</div>
@endsection

@push('scripts')<x-script nombre="accesos"/>@endpush
