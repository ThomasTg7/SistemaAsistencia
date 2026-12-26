@extends('layouts.app')
@section('titulo', $rol->exists ? $rol->nombre : 'Nuevo rol')
@include('accesos.estilos')

@php
    $catalogo = \App\Support\CatalogoPermisos::class;
    $seleccionados = (array) old('permisos', $permisos);
@endphp

@section('contenido')
    <div class="tope"><h1>{{ $rol->exists ? $rol->nombre : 'Nuevo rol' }}</h1><a class="b claro" href="{{ route('roles.index') }}">Volver a Roles y permisos</a></div>
    <div class="hoja-simple accesos-hoja">
        @include('accesos.mensajes')
        @if($origen)
            <p>Duplicando {{ $origen->nombre }}.
                @if($origen->esAdministracion()) Solo se copian las acciones delegables. @endif
            </p>
        @endif
        @if($rol->de_sistema)
            <p>{{ $rol->descripcion }} Duplica este rol para crear una versión personalizable.</p>
            @if($rol->esAdministracion())
                <p>Administración también gestiona empresas, usuarios, roles, configuración, respaldos y actividad de toda la instalación.</p>
            @endif
        @endif
        <form method="POST" action="{{ $rol->exists ? route('roles.update', $rol) : route('roles.store') }}" id="accesos-rol" class="campos accesos-form" data-iniciales='@json($permisos)'>
            @csrf
            @if($rol->exists) @method('PUT') @endif
            @unless($rol->de_sistema)
                <label>Nombre <input name="nombre" required maxlength="80" value="{{ old('nombre', $rol->nombre) }}"></label>
                <label>Descripción <textarea name="descripcion" maxlength="500" rows="3">{{ old('descripcion', $rol->descripcion) }}</textarea></label>
            @endunless
            @foreach($catalogo::GRUPOS as $grupo => $acciones)
                <fieldset>
                    <legend>{{ $grupo }}</legend>
                    @foreach($acciones as $clave => [$nombre, $ayuda])
                        <label class="accesos-casilla">
                            <input type="checkbox" name="permisos[]" value="{{ $clave }}" data-permiso="{{ $nombre }}"
                                data-requisitos='@json($catalogo::REQUISITOS[$clave] ?? [])'
                                @checked(in_array($clave, $seleccionados, true)) @disabled($rol->de_sistema)>
                            <span>{{ $nombre }}<small>{{ $ayuda }}
                                @if(isset($catalogo::REQUISITOS[$clave]))
                                    Requiere {{ collect($catalogo::REQUISITOS[$clave])->map(fn ($requisito) => $catalogo::acciones()[$requisito][0])->implode(', ') }}.
                                @endif
                            </small></span>
                        </label>
                    @endforeach
                </fieldset>
            @endforeach
            <section>
                <h2>Podrá…</h2>
                <ul data-previsualizacion>
                    @foreach($catalogo::acciones() as $clave => [$nombre])
                        @if(in_array($clave, $seleccionados, true))<li>{{ $nombre }}</li>@endif
                    @endforeach
                </ul>
            </section>

            @unless($rol->de_sistema)
                @if($rol->exists)
                    <section>
                        <h2>Cuentas afectadas</h2>
                        @if($afectadas->isEmpty())
                            <p>Actualmente no hay cuentas con este rol.</p>
                        @else
                            <ul>
                                @foreach($afectadas as $cuenta)<li>{{ $cuenta->nombre }} ({{ $cuenta->usuario }}){{ $cuenta->activo ? '' : ' · inactiva' }}</li>@endforeach
                            </ul>
                        @endif
                        <p data-cambios aria-live="polite"></p>
                    </section>
                    <label class="accesos-casilla"><input type="checkbox" name="confirmar_cambios" value="1" required> Confirmo los cambios de este rol.</label>
                @endif
                <button class="b">{{ $rol->exists ? 'Guardar cambios' : 'Crear rol' }}</button>
            @endunless
        </form>
        @if($rol->exists && !$rol->de_sistema)
            <form method="POST" action="{{ route('roles.destroy', $rol) }}" data-confirmar="¿Eliminar este rol?">
                @csrf @method('DELETE')
                @if($afectadas->isEmpty())
                    <button class="b claro">Eliminar rol</button>
                @else
                    <p>Reasigna las cuentas antes de eliminar este rol.</p>
                @endif
            </form>
        @endif
    </div>
@endsection

@push('scripts')<x-script nombre="accesos"/>@endpush
