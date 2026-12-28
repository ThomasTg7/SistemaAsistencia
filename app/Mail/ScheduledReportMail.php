<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ScheduledReportMail extends Mailable
{
    public function __construct(private string $zip, public string $fecha, public int $cantidad) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Asistencia · {$this->fecha}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.scheduled_report');
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->zip, "Asistencia-{$this->fecha}.zip")->withMime('application/zip'),
        ];
    }
}
