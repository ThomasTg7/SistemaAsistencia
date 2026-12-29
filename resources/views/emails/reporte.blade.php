@extends('emails.marco')

@section('previa', $cifra.' '.$etiqueta.'.')

@section('cuerpo')
<p style="margin:0 0 24px;font-size:16px;line-height:1.5;color:#13271a">{{ $momento }}</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 12px"><tr>
    <td bgcolor="#e4f4e5" style="padding:20px 22px;border-radius:13px">
        <p style="margin:0;font-size:46px;line-height:1;letter-spacing:-.03em;font-weight:700;color:#0a3f11">{{ $cifra }}</p>
        <p style="margin:6px 0 0;font-size:16px;line-height:1.4;font-weight:600;color:#0a3f11">{{ $etiqueta }}</p>
    </td>
</tr></table>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 24px;border:1px solid #d5e2d6;border-radius:13px;border-collapse:separate"><tr>
    <td width="52" style="padding:14px 0 14px 14px">
        <table role="presentation" cellpadding="0" cellspacing="0"><tr>
            <td width="52" height="44" align="center" bgcolor="#0f6e1c" style="border-radius:9px;font-size:13px;font-weight:700;color:#ffffff">{{ strtoupper(pathinfo($archivo, PATHINFO_EXTENSION)) }}</td>
        </tr></table>
    </td>
    <td style="padding:14px">
        <p style="margin:0;font-size:15px;line-height:1.4;font-weight:600;color:#13271a;word-break:break-all">{{ $archivo }}</p>
        <p style="margin:2px 0 0;font-size:14px;line-height:1.4;color:#56685b">{{ $detalle }}</p>
    </td>
</tr></table>
@foreach($notas as $nota)
<p style="margin:0 0 10px;font-size:15px;line-height:1.5;color:#56685b">{{ $nota }}</p>
@endforeach
@endsection
