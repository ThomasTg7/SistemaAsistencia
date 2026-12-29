@extends('layouts.app')
@section('titulo', 'Correo de asistencia')
@include('accesos.estilos')

@section('contenido')
<div class="accesos-pagina accesos-pagina-form">
    <div class="tope"><h1>Correo de asistencia</h1></div>
    @include('accesos.mensajes')
    <form method="POST" class="accesos-form" action="{{ route('ajustes.correo.guardar') }}">
        @csrf
        <div class="accesos-cuadricula">
            <section class="accesos-panel campos">
                @if($config->en_proceso)
                    <h2>Comprobar recepción</h2>
                    <p>El envío a {{ $config->correo }} está en curso o quedó sin confirmación. Actualiza la página en unos minutos y revisa la bandeja de destino antes de reintentar para evitar duplicados.</p>
                    <input type="hidden" name="inicio" value="{{ $config->en_proceso['inicio'] }}">
                    <label>Resultado
                        <select required name="resolver">
                            <option value="">Selecciona una opción</option>
                            <option value="recibido">Confirmé que se recibió</option>
                            <option value="reintentar">No se recibió, volver a intentar</option>
                        </select>
                    </label>
                @else
                    <h2>Envío diario</h2>
                    <label>Correo de confianza
                        <input type="email" name="correo" maxlength="254" autocomplete="off" placeholder="nombre@empresa.cl" value="{{ old('correo', $config->correo) }}">
                    </label>
                    <label>Hora de envío · Santiago de Chile
                        <input type="time" name="hora" required value="{{ old('hora', $config->hora) }}">
                    </label>
                    <input type="hidden" name="activo" value="0">
                    <label class="accesos-casilla"><input type="checkbox" name="activo" value="1" @checked(old('activo', $config->activo))>Activar envío diario</label>
                @endif
                <label>Contraseña de tu cuenta para guardar los cambios
                    <input required type="password" name="current_password" autocomplete="current-password">
                </label>
                <button class="b">{{ $config->en_proceso ? 'Confirmar resultado' : 'Guardar configuración' }}</button>
            </section>
            <section class="accesos-panel campos">
                <h2>{{ $config->activo ? 'Envío activo' : 'Envío pausado' }}</h2>
                <p><strong>{{ $pendientes }}</strong> jornadas pendientes, incluidos los turnos abiertos.</p>
                <p>Último envío aceptado por el servidor<br><strong>{{ $config->ultimo_envio ? $config->ultimo_envio->format('d/m/Y H:i').' · '.$config->cantidad.' jornadas' : 'Sin envíos' }}</strong></p>
                @if($config->error)
                    <p class="error" role="alert">{{ $config->error }}
                        {{ $config->reintentar_at ? 'Próximo intento desde las '.$config->reintentar_at->format('H:i').'.' : 'Guarda la configuración para reintentar.' }}
                    </p>
                @endif
                <h2>Qué recibe el destinatario</h2>
                <p>Un ZIP sin contraseña con un Excel de las jornadas nuevas o corregidas de todas las empresas hasta ayer, incluidas las incompletas y anuladas. Si sigue abierto un turno nocturno, el envío espera al cierre.</p>
                <p>Sin cambios no se envía nada. Desde Historial puedes enviar un Excel a cualquier correo, incluso con el envío diario pausado. Al activar o cambiar el correo, el destinatario recibirá todo lo pendiente desde que se habilitó esta función, incluso durante las pausas. Si ya pasó la hora, puede enviarse de inmediato.</p>
                <p>Para recuperar tu contraseña, confirma tu dirección personal en <a class="enlace" href="{{ route('cuenta') }}">Mi cuenta</a>.</p>
            </section>
        </div>
    </form>
</div>
@endsection
