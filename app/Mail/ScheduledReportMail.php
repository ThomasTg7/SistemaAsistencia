<?php

namespace App\Mail;

use App\Models\Ajustes;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

class ScheduledReportMail extends Mailable
{
    public function __construct(private string $zip, public string $fecha, public int $cantidad) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Asistencia '.Ajustes::NOMBRE.' · '.$this->dia()->isoFormat('D [de] MMMM [de] YYYY'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.reporte', text: 'emails.texto.reporte', with: [
            'titulo' => 'Reporte de asistencia',
            'momento' => Str::ucfirst($this->dia()->isoFormat('dddd D [de] MMMM [de] YYYY')),
            'cifra' => number_format($this->cantidad, 0, ',', '.'),
            'etiqueta' => $this->cantidad === 1 ? 'jornada nueva o corregida' : 'jornadas nuevas o corregidas',
            'archivo' => $this->archivo(),
            'detalle' => 'Contiene un Excel. Se abre sin contraseña.',
            'notas' => [
                'Si el ID de una jornada ya aparece en un reporte previo, esta versión reemplaza la anterior.',
                'Las horas corresponden a Santiago de Chile.',
            ],
        ]);
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->zip, $this->archivo())->withMime('application/zip'),
        ];
    }

    private function dia(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->fecha)->locale('es');
    }

    private function archivo(): string
    {
        return "Asistencia-{$this->fecha}.zip";
    }
}
