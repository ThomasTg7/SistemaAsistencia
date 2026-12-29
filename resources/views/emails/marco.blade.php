{{-- Diseño común de los correos. Tablas y estilos en línea, como exigen Gmail y Outlook. --}}
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title>{{ $titulo }}</title>
<style>
    body, table, td, p, h1, a { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif; }
    @media (max-width: 480px) {
        .fuera { padding: 0 !important; }
        .cabeza { padding: 24px 22px !important; }
        .hoja { padding: 30px 22px 32px !important; }
        .cima, .base { border-radius: 0 !important; }
        .ancho { width: 100% !important; }
    }
</style>
</head>
<body style="margin:0;padding:0;background:#f4f9f4;font-family:'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif">
<div style="display:none;max-height:0;overflow:hidden">@yield('previa')</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#f4f9f4">
<tr><td align="center" class="fuera" style="padding:36px 16px">
    <!--[if mso]><table role="presentation" width="580" cellpadding="0" cellspacing="0"><tr><td><![endif]-->
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:580px;text-align:left">
    <tr><td class="cima" bgcolor="#0a3f11" style="border-radius:13px 13px 0 0">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr><td class="cabeza" style="padding:26px 36px">
            <table role="presentation" cellpadding="0" cellspacing="0"><tr>
                <td width="64"><img src="{{ $message->embed(resource_path('img/logo-correo.png')) }}" width="64" height="64" alt="" style="display:block;border:0"></td>
                <td style="padding-left:16px">
                    <p style="margin:0;font-size:22px;line-height:1.2;letter-spacing:-.02em;font-weight:700;color:#ffffff;white-space:nowrap">{{ \App\Models\Ajustes::NOMBRE }}</p>
                    <p style="margin:2px 0 0;font-size:15px;line-height:1.3;color:#cfe8d1">Control de asistencia</p>
                </td>
            </tr></table>
        </td></tr>
        <tr><td class="hoja" bgcolor="#ffffff" style="padding:36px 36px 38px;border-radius:26px 26px 0 0">
            <h1 style="margin:0 0 12px;font-size:27px;line-height:1.15;letter-spacing:-.03em;font-weight:700;color:#13271a">{{ $titulo }}</h1>
            @yield('cuerpo')
        </td></tr>
        </table>
    </td></tr>
    <tr><td class="base" bgcolor="#e4f4e5" align="center" style="padding:18px 36px;border-radius:0 0 13px 13px">
        <p style="margin:0;font-size:14px;line-height:1.5;color:#0a3f11">Mensaje automático de <strong>{{ \App\Models\Ajustes::NOMBRE }}</strong></p>
    </td></tr>
    </table>
    <!--[if mso]></td></tr></table><![endif]-->
</td></tr>
</table>
</body>
</html>
