@extends('emails.marco')

@section('previa', 'El correo de asistencia llega bien a esta dirección.')

@section('cuerpo')
<p style="margin:0 0 24px;font-size:16px;line-height:1.5;color:#13271a">Este es un correo de prueba. Los reportes de asistencia pueden llegar a esta dirección.</p>
<p style="margin:0;font-size:15px;line-height:1.5;color:#56685b">No hay jornadas para los filtros seleccionados, por eso no lleva un Excel adjunto ni datos personales.</p>
@endsection
