@extends('layouts.app')
@section('titulo', 'Ayuda')
@include('accesos.estilos')

@section('contenido')
<div class="accesos-pagina">
    <div class="tope"><h1>Ayuda</h1></div>
    <div class="accesos-cuadricula accesos-ayuda">
        @if($pasos)
            <section class="accesos-panel campos" aria-labelledby="ayuda-configuracion">
                <h2 id="ayuda-configuracion">Primera configuración</h2>
                <p class="suave">Los pasos completados se marcan según los datos guardados. Puedes volver desde Más.</p>
                <ol class="accesos-pasos" role="list">
                    @foreach($pasos as [$texto, $ruta, $hecho])
                        <li>
                            <a href="{{ route($ruta) }}">
                                <span @class(['accesos-paso', 'accesos-paso-hecho' => $hecho]) aria-hidden="true">{{ $hecho ? '✓' : $loop->iteration }}</span>
                                <span>{{ $texto }}@if($hecho)<span class="solo-lector"> (completado)</span>@endif</span>
                            </a>
                        </li>
                    @endforeach
                </ol>
                <p>En Personas, abre una ficha para descargar su QR o selecciona varias personas para imprimir sus credenciales.</p>
                <form method="POST" action="{{ route('guia.finalizar') }}">@csrf<button class="b claro">Terminar y volver a Inicio</button></form>
            </section>
        @endif
        <section class="accesos-panel campos" aria-labelledby="ayuda-preguntas">
            <h2 id="ayuda-preguntas">Preguntas frecuentes</h2>
            <div class="accesos-preguntas">
                @can('asistencia.marcar')
                    <details class="desplegable"><summary>¿Cómo registro una marca?</summary><p>En Marcar, selecciona Ingreso, Salida o Extra y acerca el QR. Espera a que aparezca «Registrado» con el nombre de la persona. El tipo de marca se mantiene hasta que lo cambies.</p></details>
                    <details class="desplegable"><summary>¿Qué hago si falla la cámara?</summary><p>Permite el uso de la cámara en tu navegador. Mientras tanto, pulsa Marcar con RUT, escribe el RUT completo y confirma.</p></details>
                    <details class="desplegable"><summary>¿Qué significa «Sin confirmar»?</summary><p>Recupera la conexión y comprueba la marca antes de repetirla. Si no puedes confirmarla, pide a Administración que revise el historial.</p></details>
                @endcan
                @can('personas.crear')<details class="desplegable"><summary>¿Cómo agrego personas?</summary><p>En Personas, busca primero el RUT. Si ya existe una ficha inactiva, solicita su reactivación. Para una persona nueva, indica su empresa, turno y fecha de ingreso.</p></details>@endcan
                @can('personas.importar')<details class="desplegable"><summary>¿Cómo importo una planilla?</summary><p>Descarga la plantilla desde Personas, completa una fila por persona y usa los nombres de empresa y turno que muestra el sistema. Pulsa un aviso para editar la fila o usa «Corregir en grupo» para varias personas. Asigna las columnas desconocidas y descarga una copia antes de salir. Solo se agregan las filas válidas. Los reingresos se confirman aparte.</p></details>@endcan
                @can('historial.corregir')<details class="desplegable"><summary>¿Cómo corrijo una salida olvidada?</summary><p>En Historial abre la jornada del día de ingreso. Pulsa Corregir, completa la fecha y hora de salida, explica el motivo y confirma con tu contraseña.</p></details>@endcan
                @can('administrar')<details class="desplegable"><summary>¿Cómo inicio una temporada?</summary><p>Guarda el rango en Historial, revisa turnos y reactiva a quienes regresen con su fecha de ingreso. Puedes consultar temporadas anteriores sin borrar registros.</p></details>@endcan
                <details class="desplegable"><summary>¿Cómo cambio mi contraseña?</summary><p>En Mi cuenta ingresa tu clave actual y la nueva. Si la olvidaste, solicita un acceso temporal a Administración.</p></details>
            </div>
        </section>
    </div>
    <div class="accesos-pie-form"><a class="enlace" href="{{ route('inicio') }}">Volver a Inicio</a></div>
</div>
@endsection
