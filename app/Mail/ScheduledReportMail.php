<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Attachment; // Importar Attachment
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log; // Para depuración

class ScheduledReportMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $filePath;
    public string $fileName;

    /**
     * Create a new message instance.
     *
     * @param string $filePath Ruta completa al archivo Excel temporal.
     * @param string $fileName Nombre que tendrá el archivo adjunto en el correo.
     */
    public function __construct(string $filePath, string $fileName)
    {
        $this->filePath = $filePath;
        $this->fileName = $fileName; // Usar el nombre que ya incluye la fecha
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Reporte Programado de Asistencia - AgroPlus RM', // Asunto del correo
        );
    }

    /**
     * Get the message content definition.
     *
     * Usaremos una vista simple de Markdown para el cuerpo.
     * Puedes personalizarla creando el archivo:
     * resources/views/emails/scheduled_report.blade.php
     */
    public function content(): Content
    {
        return new Content(
            markdown: 'emails.scheduled_report', // Vista que crearemos
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        Log::info("Intentando adjuntar archivo: {$this->filePath} con nombre: {$this->fileName}");

        // Verificar si el archivo existe antes de intentar adjuntarlo
        if (!file_exists($this->filePath)) {
            Log::error("¡El archivo a adjuntar no existe en la ruta!: {$this->filePath}");
            // Considera lanzar una excepción o devolver un array vacío para evitar errores
            return []; // No adjuntar si no existe
        }

        return [
            // Adjuntar el archivo desde la ruta de storage temporal
            Attachment::fromPath($this->filePath)
                    ->as($this->fileName) // Nombre que verá el destinatario
                    ->withMime('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
        ];
    }
}
