<x-mail::message>
# Reporte Programado de Asistencia

Adjunto encontrarás el reporte completo de asistencia generado automáticamente.

Fecha de generación: {{ now('America/Santiago')->format('d/m/Y H:i') }}

Gracias,<br>
{{ config('app.name') }}
</x-mail::message>
