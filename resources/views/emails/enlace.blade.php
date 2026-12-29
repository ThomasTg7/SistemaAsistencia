@extends('emails.marco')

@section('previa', $previa)

@section('cuerpo')
<p style="margin:0 0 24px;font-size:16px;line-height:1.5;color:#13271a">{{ $texto }}</p>
<table role="presentation" class="ancho" cellpadding="0" cellspacing="0" style="margin:0 0 28px"><tr>
    <td align="center" bgcolor="#0f6e1c" style="border-radius:9px"><a href="{{ $actionUrl }}" style="display:block;padding:14px 28px;font-size:16px;line-height:22px;font-weight:600;color:#ffffff;text-decoration:none">{{ $actionText }}</a></td>
</tr></table>
{{-- La franja de turno de la plataforma, usada como plazo del enlace. --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 26px">
<tr>
    <td height="14" bgcolor="#0f6e1c" style="height:14px;font-size:1px;line-height:1px;border-radius:5px 0 0 5px">&nbsp;</td>
    <td width="4" bgcolor="#f5b301" style="width:4px;font-size:1px;line-height:1px">&nbsp;</td>
    <td width="22" bgcolor="#e4f4e5" style="width:22px;font-size:1px;line-height:1px;border-radius:0 5px 5px 0">&nbsp;</td>
</tr>
<tr><td colspan="3" style="padding-top:7px">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
        <td style="font-size:14px;color:#56685b">Enviado {{ $enviado }}</td>
        <td align="right" style="font-size:14px;font-weight:700;color:#13271a">Vence a las {{ $vence }}</td>
    </tr></table>
</td></tr>
</table>
<p style="margin:0;font-size:15px;line-height:1.5;color:#56685b">{{ $nota }}</p>
<div style="height:1px;line-height:1px;font-size:1px;background:#d5e2d6;margin:22px 0 20px">&nbsp;</div>
<p style="margin:0 0 10px;font-size:15px;line-height:1.5;color:#56685b">Si el botón no abre, copia este enlace en tu navegador:</p>
<p style="margin:0;font-size:14px;line-height:1.5;word-break:break-all"><a href="{{ $actionUrl }}" style="color:#0f6e1c">{{ $actionUrl }}</a></p>
@endsection
