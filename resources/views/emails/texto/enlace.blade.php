{{-- Texto plano: se imprime sin escapar para no alterar el enlace. --}}
{!! \App\Models\Ajustes::NOMBRE !!} - Control de asistencia

{!! $titulo !!}

{!! $texto !!}

{!! $actionText !!}:
{!! $actionUrl !!}

Enviado {!! $enviado !!}. Vence a las {!! $vence !!}.

{!! $nota !!}

Mensaje automático de {!! \App\Models\Ajustes::NOMBRE !!}
