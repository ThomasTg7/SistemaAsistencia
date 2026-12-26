@extends('layouts.app')
@section('titulo', 'Configuración')
@section('contenido')
<div class="tope"><h1>Configuración</h1></div>
<form class="hoja-simple campos" method="POST" action="{{ route('ajustes.guardar') }}" enctype="multipart/form-data">
    @csrf
    @if(session('aviso'))<p role="status">{{ session('aviso') }}</p>@endif
    @if($errors->any())<p role="alert" class="error">{{ $errors->first() }}</p>@endif
    <label>Nombre de la organización
        <input required maxlength="80" name="nombre" value="{{ old('nombre', $ajustes->nombre) }}">
    </label>
    <label>Logotipo
        <img width="80" height="80" style="object-fit:contain" src="{{ $ajustes->urlLogo() }}" alt="Logotipo actual">
        <input type="file" name="logo" accept="image/png,image/jpeg,image/webp">
        <small>PNG, JPG o WebP de hasta 2 MB y 3000 × 3000 píxeles.</small>
    </label>
    @if($ajustes->logo)<label class="casilla"><input type="checkbox" name="restablecer_logo" value="1">Usar logotipo original</label>@endif
    <label>Cerrar sesión después de
        <select name="duracion_sesion">
            @foreach([4,8,12,24] as $horas)
                <option value="{{ $horas * 60 }}" @selected(old('duracion_sesion',$ajustes->duracion_sesion) == $horas * 60)>{{ $horas }} horas sin actividad</option>
            @endforeach
        </select>
    </label>
    <label class="casilla"><input name="recordarme" type="checkbox" value="1" @checked($ajustes->recordarme)>Permitir «Recordarme» al entrar</label>
    <button class="b">Guardar configuración</button>
    <a href="{{ route('respaldos.index') }}">Configurar la conservación de respaldos</a>
</form>
@endsection
