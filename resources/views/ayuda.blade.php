@extends('layouts.app')
@section('titulo', 'Ayuda')
@section('contenido')
<div class="tope"><h1>Ayuda</h1></div>
<div class="hoja-simple">
    @if($pasos)
        <section class="campos">
            <h2>Primera configuración</h2>
            <p>Los pasos completados se marcan según los datos guardados. Puedes volver desde Más.</p>
            <ol>
                @foreach($pasos as [$texto,$ruta,$hecho])
                    <li><a class="enlace" href="{{ route($ruta) }}">{{ $hecho ? '✓' : $loop->iteration.'.' }} {{ $texto }}</a></li>
                @endforeach
            </ol>
            <p>En Personas, abre una ficha para descargar su QR o selecciona varias personas para imprimir sus credenciales.</p>
            <form method="POST" action="{{ route('guia.finalizar') }}">@csrf<button class="b claro">Terminar y volver a Inicio</button></form>
        </section>
    @endif
    <section>
        <h2>Preguntas frecuentes</h2>
        @can('asistencia.marcar')
            <details class="desplegable"><summary>¿Cómo registro una marca?</summary><p>En Marcar, selecciona Ingreso, Salida o Extra y acerca el QR. Espera a que aparezca «Registrado» con el nombre de la persona. El tipo de marca se mantiene hasta que lo cambies.</p></details>
            <details class="desplegable"><summary>¿Qué hago si falla la cámara?</summary><p>Permite el uso de la cámara en tu navegador. Mientras tanto, pulsa Marcar con RUT, escribe el RUT completo y confirma.</p></details>
            <details class="desplegable"><summary>¿Qué significa «Sin confirmar»?</summary><p>Recupera la conexión y comprueba la marca antes de repetirla. Si no puedes confirmarla, pide a Administración que revise el historial.</p></details>
        @endcan
        @can('personas.crear')<details class="desplegable"><summary>¿Cómo agrego personas?</summary><p>En Personas, busca primero el RUT. Si ya existe una ficha inactiva, solicita su reactivación. Para una persona nueva, indica su empresa, turno y fecha de ingreso.</p></details>@endcan
        @can('personas.importar')<details class="desplegable"><summary>¿Cómo importo una planilla?</summary><p>Descarga la plantilla desde Personas, completa una fila por persona y usa los nombres de empresa y turno que muestra el sistema. Revisa las filas con errores antes de confirmar.</p></details>@endcan
        @can('historial.corregir')<details class="desplegable"><summary>¿Cómo corrijo una salida olvidada?</summary><p>En Historial abre la jornada del día de ingreso. Pulsa Corregir, completa la fecha y hora de salida, explica el motivo y confirma con tu contraseña.</p></details>@endcan
        @can('administrar')<details class="desplegable"><summary>¿Cómo inicio una temporada?</summary><p>Guarda el rango en Historial, revisa turnos y reactiva a quienes regresen con su fecha de ingreso. Puedes consultar temporadas anteriores sin borrar registros.</p></details>@endcan
        <details class="desplegable"><summary>¿Cómo cambio mi contraseña?</summary><p>En Mi cuenta ingresa tu clave actual y la nueva. Si la olvidaste, solicita un acceso temporal a Administración.</p></details>
    </section>
    <a href="{{ route('inicio') }}">Volver a Inicio</a>
</div>
@endsection
