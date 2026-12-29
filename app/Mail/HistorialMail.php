<?php

namespace App\Mail;

use App\Models\Ajustes;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Excel de las jornadas elegidas en Historial, enviado a mano. */
class HistorialMail extends Mailable
{
    public function __construct(private string $excel, private CarbonImmutable $ahora, private int $cantidad) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Historial de asistencia '.Ajustes::NOMBRE.' · '.$this->ahora->locale('es')->isoFormat('D [de] MMMM [de] YYYY'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.reporte', text: 'emails.texto.reporte', with: [
            'titulo' => 'Historial de asistencia',
            'momento' => 'Enviado el '.$this->ahora->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY [a las] HH:mm'),
            'cifra' => number_format($this->cantidad, 0, ',', '.'),
            'etiqueta' => $this->cantidad === 1 ? 'jornada seleccionada en Historial' : 'jornadas seleccionadas en Historial',
            'archivo' => $this->archivo(),
            'detalle' => 'Se abre con Excel.',
            'notas' => ['Las horas corresponden a Santiago de Chile.'],
        ]);
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->excel, $this->archivo())
                ->withMime('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
        ];
    }

    private function archivo(): string
    {
        return 'Asistencia_'.$this->ahora->format('Y-m-d_H-i').'.xlsx';
    }
}
