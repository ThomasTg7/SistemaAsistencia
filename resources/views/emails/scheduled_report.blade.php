<x-mail::message>
# Reporte Programado de Asistencia

Adjunto encontrarás el reporte completo de asistencia generado automáticamente.

Fecha de generación: {{ \Carbon\Carbon::now()->format('d/m/Y H:i:s') }}

Gracias,<br>
{{ config('app.name') }}
</x-mail::message>
