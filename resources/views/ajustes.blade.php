@extends('layouts.app')
@section('titulo', 'Configuración')
@include('accesos.estilos')

@section('contenido')
<div class="accesos-pagina accesos-pagina-form">
    <div class="tope"><h1>Configuración</h1></div>
    @if(session('aviso'))<p class="accesos-estado" role="status">{{ session('aviso') }}</p>@endif
    @include('accesos.mensajes')
    <a class="enlace" href="{{ route('ajustes.correo') }}">Configurar correo de asistencia y hora de envío</a>
    <form class="accesos-form" method="POST" action="{{ route('ajustes.guardar') }}" enctype="multipart/form-data">
        @csrf
        <div class="accesos-cuadricula">
            <section class="accesos-panel campos" aria-labelledby="ajustes-identidad">
                <h2 id="ajustes-identidad">Identidad de la organización</h2>
                <label>Nombre de la organización
                    <input required maxlength="80" name="nombre" value="{{ old('nombre', $ajustes->nombre) }}">
                </label>
                <div class="accesos-logotipo">
                    <img width="68" height="68" src="{{ $ajustes->urlLogo() }}" alt="Logotipo actual">
                    <label>Logotipo
                        <input type="file" name="logo" accept="image/png,image/jpeg,image/webp">
                        <small>PNG, JPG o WebP de hasta 2 MB y 3000 × 3000 píxeles.</small>
                    </label>
                </div>
                @if($ajustes->logo)<label class="accesos-casilla"><input type="checkbox" name="restablecer_logo" value="1">Usar logotipo original</label>@endif
            </section>
            <section class="accesos-panel campos" aria-labelledby="ajustes-sesiones">
                <h2 id="ajustes-sesiones">Sesiones</h2>
                <label>Cerrar sesión después de
                    <select name="duracion_sesion">
                        @foreach([4, 8, 12, 24] as $horas)
                            <option value="{{ $horas * 60 }}" @selected(old('duracion_sesion', $ajustes->duracion_sesion) == $horas * 60)>{{ $horas }} horas sin actividad</option>
                        @endforeach
                    </select>
                </label>
                <label class="accesos-casilla"><input name="recordarme" type="checkbox" value="1" @checked($ajustes->recordarme)>Permitir «Recordarme» al entrar</label>
            </section>
        </div>
        <div class="accesos-pie-form">
            <button class="b">Guardar configuración</button>
            <a class="enlace" href="{{ route('respaldos.index') }}">Configurar la conservación de respaldos</a>
        </div>
    </form>
    <section class="accesos-panel campos reinicio" aria-labelledby="titulo-reinicio">
        <h2 id="titulo-reinicio">Borrar datos de la operación</h2>
        <p>Elige qué quieres borrar en todas las empresas. Podrás revisar las cantidades antes de confirmar.</p>
        <form class="accesos-form" method="GET" action="{{ route('ajustes.revisar') }}">
            <fieldset>
                <legend>Alcance del borrado</legend>
                <label class="accesos-casilla"><input type="radio" name="alcance" value="asistencias" required>
                    <span>Solo asistencias<small>Elimina las jornadas, marcas y correcciones. Conserva las fichas de los trabajadores.</small></span>
                </label>
                <label class="accesos-casilla"><input type="radio" name="alcance" value="personas">
                    <span>Asistencias y trabajadores<small>Elimina también las fichas activas e inactivas, sus períodos y cambios de turno. Conserva empresas, turnos y temporadas.</small></span>
                </label>
                <label class="accesos-casilla"><input type="radio" name="alcance" value="operacion">
                    <span>Toda la operación<small>Elimina todo lo anterior, las empresas, sus turnos, las temporadas y las asignaciones de cuentas a empresas.</small></span>
                </label>
            </fieldset>
            <p class="suave">Siempre se conservan las cuentas, roles, configuración, respaldos y el registro de actividad.</p>
            <div class="accesos-pie-form">
                <button class="b peligro" type="submit">Revisar datos a borrar</button>
                <a class="enlace" href="{{ route('respaldos.index') }}">Crear un respaldo</a>
            </div>
        </form>
    </section>
</div>
@endsection
