@extends('layouts.app')
@section('titulo', $rol->exists ? $rol->nombre : 'Nuevo rol')
@include('accesos.estilos')

@php
    $catalogo = \App\Support\CatalogoPermisos::class;
    $seleccionados = (array) old('permisos', $permisos);
@endphp

@section('contenido')
<div class="accesos-pagina accesos-pagina-form">
    <div class="tope"><h1>{{ $rol->exists ? $rol->nombre : 'Nuevo rol' }}</h1><a class="b claro" href="{{ route('roles.index') }}">Volver a Roles y permisos</a></div>
    @include('accesos.mensajes')
    @if($origen || $rol->de_sistema)
        <div class="accesos-panel accesos-notas">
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
        </div>
    @endif
    <form method="POST" action="{{ $rol->exists ? route('roles.update', $rol) : route('roles.store') }}" id="accesos-rol" class="accesos-form" data-iniciales='@json($permisos)'>
        @csrf
        @if($rol->exists) @method('PUT') @endif
        @unless($rol->de_sistema)
            <div class="accesos-panel accesos-cuadricula">
                <label>Nombre <input name="nombre" required maxlength="80" value="{{ old('nombre', $rol->nombre) }}"></label>
                <label>Descripción <textarea name="descripcion" maxlength="500" rows="3">{{ old('descripcion', $rol->descripcion) }}</textarea></label>
            </div>
        @endunless
        <div class="accesos-cuadricula accesos-permisos">
            @foreach($catalogo::GRUPOS as $grupo => $acciones)
                <div @class(['accesos-panel', 'accesos-permisos-personas' => $grupo === 'Personas'])>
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
                </div>
            @endforeach
        </div>
        <div class="accesos-cuadricula">
            <section class="accesos-panel campos" aria-labelledby="accesos-previsualizacion">
                <h2 id="accesos-previsualizacion">Podrá…</h2>
                <ul class="accesos-resumen-lista" data-previsualizacion>
                    @foreach($catalogo::acciones() as $clave => [$nombre])
                        @if(in_array($clave, $seleccionados, true))<li>{{ $nombre }}</li>@endif
                    @endforeach
                </ul>
            </section>

            @if($rol->exists && !$rol->de_sistema)
                <section class="accesos-panel campos" aria-labelledby="accesos-afectadas">
                    <h2 id="accesos-afectadas">Cuentas afectadas</h2>
                    @if($afectadas->isEmpty())
                        <p>Actualmente no hay cuentas con este rol.</p>
                    @else
                        <ul class="accesos-resumen-lista">
                            @foreach($afectadas as $cuenta)<li>{{ $cuenta->nombre }} ({{ $cuenta->usuario }}){{ $cuenta->activo ? '' : ' · inactiva' }}</li>@endforeach
                        </ul>
                    @endif
                    <p class="suave" data-cambios aria-live="polite"></p>
                </section>
            @endif
        </div>
        @unless($rol->de_sistema)
            <div class="accesos-pie-form">
                @if($rol->exists)
                    <label class="accesos-casilla"><input type="checkbox" name="confirmar_cambios" value="1" required> Confirmo los cambios de este rol.</label>
                @endif
                <button class="b">{{ $rol->exists ? 'Guardar cambios' : 'Crear rol' }}</button>
            </div>
        @endunless
    </form>
    @if($rol->exists && !$rol->de_sistema)
        <form class="accesos-eliminar" method="POST" action="{{ route('roles.destroy', $rol) }}" data-confirmar="¿Eliminar este rol?">
            @csrf @method('DELETE')
            @if($afectadas->isEmpty())
                <button class="b peligro">Eliminar rol</button>
            @else
                <p class="suave">Reasigna las cuentas antes de eliminar este rol.</p>
            @endif
        </form>
    @endif
</div>
@endsection

@push('scripts')<x-script nombre="accesos"/>@endpush
