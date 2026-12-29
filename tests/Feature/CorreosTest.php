<?php

namespace Tests\Feature;

use App\Mail\HistorialMail;
use App\Mail\PruebaMail;
use App\Mail\ScheduledReportMail;
use App\Models\Ajustes;
use App\Notifications\ConfirmarCorreo;
use App\Notifications\RecuperarClave;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;

class CorreosTest extends TestCase
{
    use CreaAsistencia, RefreshDatabase;

    private const URL = 'https://ejemplo.test/confirmar?cuenta=jefa&token=abc';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo($this->hora('2026-12-29 10:30'));
    }

    /** Envía de verdad por el transporte de pruebas y devuelve el mensaje armado. */
    private function enviar(string $tipo): Email
    {
        $mensaje = null;
        Event::listen(function (MessageSending $e) use (&$mensaje) {
            $mensaje = $e->message;
        });
        $destino = 'destino@example.com';
        match ($tipo) {
            'clave' => Notification::route('mail', $destino)->notify(new class('token') extends RecuperarClave
            {
                protected function resetUrl($notifiable): string
                {
                    return 'https://ejemplo.test/confirmar?cuenta=jefa&token=abc';
                }
            }),
            'confirmar' => Notification::route('mail', $destino)->notify(new ConfirmarCorreo(self::URL, now()->addHour())),
            'diario' => Mail::to($destino)->send(new ScheduledReportMail('zip', '2026-12-29', 48)),
            'historial' => Mail::to($destino)->send(new HistorialMail('excel', CarbonImmutable::parse('2026-12-29 10:30', 'America/Santiago'), 1)),
            'prueba' => Mail::to($destino)->send(new PruebaMail),
        };

        return $mensaje;
    }

    /** @return array<string, array{string, string, list<string>, list<string>}> */
    public static function correos(): array
    {
        return [
            'recuperar contraseña' => ['clave', 'Recupera tu contraseña de AGROPLUS RM', ['Elegir contraseña', 'Enviado 10:30', 'Vence a las 11:30', 'una sola vez'], []],
            'confirmar correo' => ['confirmar', 'Confirma tu correo en AGROPLUS RM', ['Confirmar correo', 'Enviado 10:30', 'Vence a las 11:30'], []],
            'reporte diario' => ['diario', 'Asistencia AGROPLUS RM · 29 de diciembre de 2026', ['Martes 29 de diciembre de 2026', '48', 'jornadas nuevas o corregidas', 'sin contraseña', 'reemplaza la anterior'], ['Asistencia-2026-12-29.zip']],
            'historial' => ['historial', 'Historial de asistencia AGROPLUS RM · 29 de diciembre de 2026', ['a las 10:30', 'jornada seleccionada en Historial'], ['Asistencia_2026-12-29_10-30.xlsx']],
            'prueba' => ['prueba', 'Prueba de correo de AGROPLUS RM', ['Este es un correo de prueba', 'datos personales'], []],
        ];
    }

    #[DataProvider('correos')]
    public function test_cada_correo_lleva_el_diseno_y_el_nombre_completo(string $tipo, string $asunto, array $textos, array $adjuntos): void
    {
        config(['mail.from.address' => 'asistencia@example.com']);
        $mensaje = $this->enviar($tipo);

        $this->assertSame($asunto, $mensaje->getSubject());
        $this->assertSame('AGROPLUS RM', $mensaje->getFrom()[0]->getName());
        foreach ([$mensaje->getHtmlBody(), $mensaje->getTextBody()] as $cuerpo) {
            foreach (['AGROPLUS RM', ...$textos, ...$adjuntos] as $texto) {
                $this->assertStringContainsString($texto, $cuerpo);
            }
            $this->assertDoesNotMatchRegularExpression('/agroplus(?! RM\b)/i', $cuerpo);
            $this->assertDoesNotMatchRegularExpression('/Regards|rights reserved|trouble clicking/i', $cuerpo);
        }
        $this->assertStringContainsString('#0a3f11', $mensaje->getHtmlBody());

        $partes = collect($mensaje->getAttachments())->groupBy(fn ($parte) => $parte->getDisposition());
        $this->assertCount(1, $partes['inline']);
        $this->assertStringContainsString('cid:'.$partes['inline'][0]->getContentId(), $mensaje->getHtmlBody());
        $this->assertSame($adjuntos, $partes->get('attachment', collect())->map(fn ($parte) => $parte->getFilename())->all());
    }

    #[DataProvider('enlaces')]
    public function test_el_enlace_llega_completo_en_ambas_versiones(string $tipo): void
    {
        $mensaje = $this->enviar($tipo);
        $this->assertStringContainsString('href="'.e(self::URL).'"', $mensaje->getHtmlBody());
        $this->assertStringContainsString(self::URL, $mensaje->getTextBody());
    }

    public static function enlaces(): array
    {
        return [['clave'], ['confirmar']];
    }

    public function test_el_nombre_corto_guardado_se_muestra_completo_y_otro_nombre_se_respeta(): void
    {
        $this->assertSame('AGROPLUS RM', (new Ajustes)->nombre);
        DB::table('ajustes')->insert(['id' => 1, 'nombre' => 'AGROPLUS']);
        $this->get('/login')->assertOk()->assertSee('· AGROPLUS RM</title>', false);

        $ajustes = Ajustes::find(1);
        foreach (['Agroplus', 'AGROPLUS R.M', 'agroplus rm', 'AGROPLUS R.M.'] as $nombre) {
            $ajustes->nombre = $nombre;
            $ajustes->save();
            $this->assertDatabaseHas('ajustes', ['nombre' => 'AGROPLUS RM']);
        }
        $ajustes->nombre = 'Los Álamos';
        $this->assertSame('Los Álamos', $ajustes->nombre);
    }

    public function test_trabaja_con_nosotros_usa_el_nombre_completo(): void
    {
        $html = file_get_contents(resource_path('views/trabaja.blade.php'));
        $this->assertStringContainsString('AGROPLUS RM', $html);
        $this->assertDoesNotMatchRegularExpression('/AGROPLUS(?! RM\b)/', $html);
    }
}
