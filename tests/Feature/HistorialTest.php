<?php

namespace Tests\Feature;

use App\Asistencia\OrigenMarca;
use App\Asistencia\RegistrarMarca;
use App\Asistencia\ReporteAsistencia;
use App\Asistencia\TipoMarca;
use App\Models\Jornada;
use App\Models\ScheduledReportConfig;
use App\Models\Trabajador;
use App\Models\Turno;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;

class HistorialTest extends TestCase
{
    use CreaAsistencia, RefreshDatabase;

    private Turno $noche;

    private Jornada $jornada;

    protected function setUp(): void
    {
        parent::setUp();
        $this->noche = $this->crearTurnoNoche($this->crearEmpresa());
        $this->crearTrabajador($this->noche);
        foreach ([[TipoMarca::Ingreso, '2026-12-21 17:05'], [TipoMarca::Salida, '2026-12-22 00:58'], [TipoMarca::Extra, '2026-12-22 01:55']] as [$tipo, $hora]) {
            $this->jornada = app(RegistrarMarca::class)->registrar('12345678-5', $tipo, $this->hora($hora), OrigenMarca::Qr)->jornada;
        }
        CarbonImmutable::setTestNow($this->hora('2026-12-23 12:00'));
        $this->actingAs($this->crearUsuario());
    }

    public function test_muestra_una_fila_por_jornada_con_totales(): void
    {
        $this->get('/historial-asistencia')->assertOk()
            ->assertSeeInOrder(['Ana María Soto Pérez', '17:05', '01:55', 'Con horas extra', '12.345.678-5', '00:58'])
            ->assertViewHas('totales', ['jornadas' => 1, 'horas_extra' => 1, 'por_resolver' => 0]);
        $this->get('/historial-asistencia?estado=incompleta')->assertOk()->assertSee('No hay jornadas con estos filtros');
        $this->get('/historial-asistencia/tabla-asistencias')->assertRedirect('/historial-asistencia');
    }

    public function test_abre_en_el_ultimo_dia_con_asistencia(): void
    {
        app(RegistrarMarca::class)->registrar('12345678-5', TipoMarca::Ingreso, $this->hora('2026-12-18 17:00'), OrigenMarca::Qr);

        $this->get('/historial-asistencia')->assertViewHas('dia', '2026-12-21')->assertViewHas('totales', fn ($t) => $t['jornadas'] === 1);
        $this->get('/historial-asistencia?todos=1')->assertViewHas('dia', null)->assertViewHas('totales', fn ($t) => $t['jornadas'] === 2);
        $this->get('/historial-asistencia?rut=soto')->assertViewHas('dia', null)->assertViewHas('totales', fn ($t) => $t['jornadas'] === 2);
        $this->get('/historial-asistencia?estado=por_resolver')->assertViewHas('totales', fn ($t) => $t['jornadas'] === 1 && $t['por_resolver'] === 1);
        $this->get('/historial-asistencia')->assertViewHas('dias', fn ($d) => $d->firstWhere('fecha', '2026-12-18')['pendiente'] && ! $d->firstWhere('fecha', '2026-12-21')['pendiente']);
    }

    public function test_dias_van_del_mas_antiguo_al_mas_nuevo_y_no_se_mueven_al_elegir_uno(): void
    {
        $semana = ['2026-12-17', '2026-12-18', '2026-12-19', '2026-12-20', '2026-12-21', '2026-12-22', '2026-12-23'];
        foreach (['', '?desde=2026-12-17&hasta=2026-12-17', '?desde=2026-12-23&hasta=2026-12-23'] as $consulta) {
            $this->get("/historial-asistencia$consulta")->assertViewHas('dias', fn ($d) => $d->pluck('fecha')->all() === $semana);
        }
        $this->get('/historial-asistencia?desde=2026-12-16&hasta=2026-12-16')->assertViewHas('dias', fn ($d) => $d->last()['fecha'] === '2026-12-16');
    }

    public function test_busca_por_rut_o_nombre_sin_importar_formato_ni_tildes(): void
    {
        foreach (['12.345.678-5', '123456785', '12345678', 'Ana', 'soto PEREZ', 'pérez, maría'] as $texto) {
            $this->assertSame(1, Trabajador::buscar($texto)->count(), $texto);
        }
        foreach (['87654321', 'Ana Rojas', '%'] as $texto) {
            $this->assertSame(0, Trabajador::buscar($texto)->count(), $texto);
        }
    }

    public function test_muestra_el_motivo_de_un_registro_manual(): void
    {
        app(RegistrarMarca::class)->registrar('12345678-5', TipoMarca::Ingreso, $this->hora('2026-12-20 16:00'), OrigenMarca::Manual, 'admin', '2026-12-20', 'Sin credencial');

        $this->get('/historial-asistencia?desde=2026-12-20&hasta=2026-12-20')->assertSee('Registro manual: Sin credencial')->assertSee('Ingresado a mano');
    }

    public function test_filtros_invalidos_no_rompen_la_pantalla(): void
    {
        $this->get('/historial-asistencia?desde=ayer&estado=x&empresa_id=abc')->assertRedirect('/historial-asistencia');
    }

    public function test_corrige_con_clave_y_motivo(): void
    {
        $datos = ['ingreso' => '2026-12-21T17:05', 'salida' => '2026-12-22T00:58', 'extra' => '2026-12-22T02:55', 'motivo' => 'Olvidó marcar'];
        $url = "/jornadas/{$this->jornada->id}";

        $this->putJson($url, $datos + ['password' => 'otra'])->assertUnprocessable()
            ->assertJsonPath('errors.password.0', 'La contraseña es incorrecta.');
        $this->assertSame(1, $this->jornada->fresh()->horas_extra);

        $this->putJson($url, $datos + ['password' => 'clave-de-prueba'])->assertOk();
        $this->assertSame('02:55', $this->jornada->fresh()->extra_at->format('H:i'));
        $this->get('/historial-asistencia')->assertSee('Olvidó marcar');

        $this->putJson($url, array_merge($datos, ['password' => 'clave-de-prueba', 'salida' => null]))->assertUnprocessable()
            ->assertJsonPath('message', 'Falta la salida.');
    }

    public function test_anular_conserva_las_marcas_y_oculta_la_jornada(): void
    {
        $this->postJson("/jornadas/{$this->jornada->id}/anular", ['password' => 'clave-de-prueba', 'motivo' => 'Otra persona'])->assertOk();

        $this->assertTrue($this->jornada->fresh()->estaVacia());
        $this->assertSame(3, $this->jornada->marcas()->count());
        $this->get('/historial-asistencia')->assertOk()->assertSee('No hay jornadas.')
            ->assertViewHas('jornadas', fn ($jornadas) => $jornadas->total() === 0);
        $this->get('/historial-asistencia?rut=12345678')->assertOk()
            ->assertSee('No hay jornadas con estos filtros.');
    }

    public function test_coordinador_solo_consulta(): void
    {
        $this->actingAs($this->crearUsuario('coordinador'));

        $this->get('/historial-asistencia')->assertOk()->assertDontSee('Eliminar todo')->assertDontSee('Corregir');
        $this->putJson("/jornadas/{$this->jornada->id}", [])->assertForbidden();
        $this->get('/historial-asistencia/excel')->assertForbidden();
    }

    public function test_descarga_excel_legible(): void
    {
        $r = $this->get('/historial-asistencia/excel?rut=12345678')->assertOk();
        $this->assertStringContainsString('.xlsx', $r->headers->get('content-disposition'));

        $archivo = tempnam(sys_get_temp_dir(), 'xls');
        file_put_contents($archivo, $r->streamedContent());
        $this->assertSame('12.345.678-5', IOFactory::load($archivo)->getSheetByName('Registro Bruto')->getCell('C2')->getValue());
        unlink($archivo);
        $this->get('/historial-asistencia/backup-completo')->assertNotFound();
    }

    public function test_el_historial_no_se_puede_vaciar_incluso_como_admin(): void
    {
        $antes = DB::table('marcas')->count();
        $this->get('/historial-asistencia')->assertOk()->assertDontSee('Eliminar todo');
        $this->deleteJson('/historial-asistencia/eliminar-todo', ['clave' => 'ELIMINAR'])->assertNotFound();
        $this->assertSame(1, Jornada::count());
        $this->assertSame($antes, DB::table('marcas')->count());
    }

    /** Los archivos adjuntos, sin el logotipo incrustado en el diseño. */
    private function adjuntos(\Symfony\Component\Mime\Email $mensaje): array
    {
        return array_values(array_filter($mensaje->getAttachments(), fn ($parte) => $parte->getDisposition() === 'attachment'));
    }

    public function test_correo_diario_lleva_el_excel_y_borra_el_temporal(): void
    {
        $this->activarCorreo();
        $enviados = [];
        // El adjunto se lee al enviar, antes de que el comando borre el temporal.
        Event::listen(function (MessageSending $e) use (&$enviados) {
            $enviados[] = [$e->message->getTo()[0]->getAddress(), $this->adjuntos($e->message)[0]->getBody()];
        });
        $this->artisan('app:send-scheduled-report')->assertSuccessful();

        $this->artisan('app:send-scheduled-report')->assertSuccessful();
        $this->assertCount(1, $enviados);
        $this->assertSame('destino@example.com', $enviados[0][0]);
        $archivo = tempnam(sys_get_temp_dir(), 'prueba');
        try {
            file_put_contents($archivo, $enviados[0][1]);
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($archivo));
            $this->assertSame(\ZipArchive::EM_NONE, $zip->statIndex(0)['encryption_method']);
            $excel = $zip->getFromName('Asistencia.xlsx');
            $zip->close();
            file_put_contents($archivo, $excel);
            $hoja = IOFactory::load($archivo)->getActiveSheet();
            $this->assertSame(2, $hoja->getHighestRow());
            $this->assertSame('2026-12-22 00:58', $hoja->getCell('I2')->getValue());
        } finally {
            unlink($archivo);
        }
        $this->assertSame([], File::glob(storage_path('app/temp/*.xlsx')));
    }

    private function activarCorreo(): void
    {
        $this->post('/configuracion/correo', [
            'correo' => 'destino@example.com', 'hora' => '06:00', 'activo' => '1',
            'current_password' => 'clave-de-prueba',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(ScheduledReportConfig::actual()->activo);
    }

    public function test_correo_es_privado_y_pausado_por_defecto(): void
    {
        $this->get('/configuracion/correo')->assertOk()->assertSee('Envío pausado');
        $this->artisan('app:send-scheduled-report')->assertSuccessful();
        $this->assertNotNull($this->jornada->fresh()->reporte_pendiente);
        $this->post('/configuracion/correo', ['current_password' => 'incorrecta'])->assertSessionHasErrors('current_password');
        $this->activarCorreo();
        $this->get('/configuracion/correo')->assertOk()->assertDontSee('Clave del ZIP');
        $this->actingAs($this->crearUsuario('coordinador'));
        $this->get('/configuracion/correo')->assertForbidden();
        $this->post('/configuracion/correo')->assertForbidden();
    }

    public function test_correo_respeta_hora_y_solo_reenvia_cambios(): void
    {
        $this->activarCorreo();
        $total = 0;
        Event::listen(function (MessageSending $e) use (&$total) {
            $total++;
        });
        $ejecutar = function (string $hora) {
            CarbonImmutable::setTestNow($this->hora($hora));
            $this->artisan('app:send-scheduled-report')->assertSuccessful();
        };
        $ejecutar('2026-12-22 05:59');
        $this->assertSame(0, $total);
        $ejecutar('2026-12-22 06:00');
        $ejecutar('2026-12-23 06:00');
        $this->assertSame(1, $total);
        $this->assertNull($this->jornada->fresh()->reporte_pendiente);
        $this->putJson("/jornadas/{$this->jornada->id}", [
            'ingreso' => '2026-12-21T17:05', 'salida' => '2026-12-22T01:00', 'extra' => null,
            'motivo' => 'Error de tipeo', 'password' => 'clave-de-prueba',
        ])->assertSuccessful();
        $ejecutar('2026-12-23 09:00');
        $this->assertSame(1, $total);
        $ejecutar('2026-12-24 06:01');
        $this->assertSame(2, $total);
    }

    public function test_correo_espera_turno_nocturno_y_conserva_cambios_simultaneos(): void
    {
        $this->activarCorreo();
        ScheduledReportConfig::query()->update(['hora' => '00:00']);
        CarbonImmutable::setTestNow($this->hora('2026-12-22 00:05'));
        $this->artisan('app:send-scheduled-report')->assertSuccessful();
        $this->assertNull(ScheduledReportConfig::actual()->ultimo_dia);
        CarbonImmutable::setTestNow($this->hora('2026-12-22 06:00'));
        Event::listen(function (MessageSending $e) {
            $this->jornada->salida_at = $this->hora('2026-12-22 01:00');
            $this->jornada->save();
        });
        $this->artisan('app:send-scheduled-report')->assertSuccessful();
        $this->assertSame(1, ScheduledReportConfig::actual()->cantidad);
        $this->assertNotNull($this->jornada->fresh()->reporte_pendiente);
    }

    public function test_correo_reintenta_rechazo_temporal_y_detiene_envio_incierto(): void
    {
        $this->activarCorreo();
        $intentos = 0;
        Event::listen(function (MessageSending $e) use (&$intentos) {
            if (++$intentos === 1) {
                throw new \Symfony\Component\Mailer\Exception\UnexpectedResponseException('Temporal', 451);
            }
            throw new \RuntimeException('Conexión perdida');
        });
        $this->artisan('app:send-scheduled-report')->assertFailed();
        $this->artisan('app:send-scheduled-report')->assertSuccessful();
        CarbonImmutable::setTestNow($this->hora('2026-12-23 12:16'));
        $this->artisan('app:send-scheduled-report')->assertFailed();
        $this->artisan('app:send-scheduled-report')->assertSuccessful();
        $this->assertSame(2, $intentos);
        $this->get('/configuracion/correo')->assertOk()->assertSee('Comprobar recepción');
        $this->post('/configuracion/correo', [
            'resolver' => 'recibido', 'inicio' => ScheduledReportConfig::actual()->en_proceso['inicio'],
            'current_password' => 'clave-de-prueba',
        ])->assertSessionHasNoErrors();
        $this->assertNull($this->jornada->fresh()->reporte_pendiente);
    }

    public function test_correo_se_recupera_solo_cuando_vuelve_el_servidor(): void
    {
        $this->activarCorreo();
        $enviados = 0;
        Event::listen(function (MessageSending $e) use (&$enviados) {
            $enviados++;
        });
        // Puerto local recién liberado: la conexión se rechaza de verdad.
        $servidor = stream_socket_server('tcp://127.0.0.1:0');
        $puerto = (int) substr(strrchr(stream_socket_get_name($servidor, false), ':'), 1);
        fclose($servidor);
        $anterior = config('mail.default');
        config(['mail.default' => 'smtp', 'mail.mailers.smtp' => [
            'transport' => 'smtp', 'scheme' => 'smtp', 'host' => '127.0.0.1', 'port' => $puerto, 'timeout' => 5,
        ]]);

        // Tres intentos cada 15 minutos y después uno por hora.
        foreach (['12:00' => '12:15', '12:15' => '12:30', '12:30' => '13:30', '13:30' => '14:30'] as $hora => $siguiente) {
            CarbonImmutable::setTestNow($this->hora("2026-12-23 $hora"));
            $this->artisan('app:send-scheduled-report')->assertFailed();
            $config = ScheduledReportConfig::actual();
            $this->assertNull($config->en_proceso);
            $this->assertStringContainsString('No se pudo conectar', $config->error);
            $this->assertSame($siguiente, $config->reintentar_at->format('H:i'));
        }
        $this->assertNotNull($this->jornada->fresh()->reporte_pendiente);

        config(['mail.default' => $anterior]);
        CarbonImmutable::setTestNow($this->hora('2026-12-23 14:29'));
        $this->artisan('app:send-scheduled-report')->assertSuccessful();
        $this->assertSame(0, $enviados);
        CarbonImmutable::setTestNow($this->hora('2026-12-23 14:30'));
        $this->artisan('app:send-scheduled-report')->assertSuccessful();
        $config = ScheduledReportConfig::actual();
        $this->assertSame([1, null, 0], [$enviados, $config->error, $config->intentos]);
        $this->assertNull($this->jornada->fresh()->reporte_pendiente);
    }

    public function test_correo_sigue_reintentando_un_rechazo_temporal_pero_no_uno_definitivo(): void
    {
        $this->activarCorreo();
        $codigo = 451;
        Event::listen(function (MessageSending $e) use (&$codigo) {
            throw new \Symfony\Component\Mailer\Exception\UnexpectedResponseException('Rechazo', $codigo);
        });
        foreach (['12:00' => '12:15', '12:15' => '12:30', '12:30' => '13:30'] as $hora => $siguiente) {
            CarbonImmutable::setTestNow($this->hora("2026-12-23 $hora"));
            $this->artisan('app:send-scheduled-report')->assertFailed();
            $this->assertSame($siguiente, ScheduledReportConfig::actual()->reintentar_at?->format('H:i'));
        }
        $codigo = 550;
        CarbonImmutable::setTestNow($this->hora('2026-12-23 13:30'));
        $this->artisan('app:send-scheduled-report')->assertFailed();
        $this->assertNull(ScheduledReportConfig::actual()->reintentar_at);
    }

    public function test_inicio_avisa_a_administracion_si_el_envio_diario_tiene_un_problema(): void
    {
        $this->activarCorreo();
        $aviso = 'Problema con el envío diario';
        $this->get('/inicio')->assertOk()->assertDontSee($aviso);

        ScheduledReportConfig::actual()->forceFill([
            'error' => 'No se pudo conectar.', 'reintentar_at' => $this->hora('2026-12-23 12:15'),
        ])->save();
        $this->get('/inicio')->assertSee($aviso)->assertSee('No se pudo conectar.')
            ->assertSee('Próximo intento desde las 12:15.')->assertSee(route('ajustes.correo'));

        // Un envío recién iniciado es normal; uno que lleva 15 minutos quedó sin confirmar.
        $config = ScheduledReportConfig::actual();
        $config->limpiarError();
        $config->en_proceso = ['inicio' => $this->hora('2026-12-23 11:45')->toIso8601String(), 'versiones' => []];
        $config->save();
        $this->get('/inicio')->assertSee($aviso)->assertSee('quedó sin confirmar');
        CarbonImmutable::setTestNow($this->hora('2026-12-23 11:55'));
        $this->get('/inicio')->assertDontSee($aviso);

        CarbonImmutable::setTestNow($this->hora('2026-12-23 12:30'));
        $this->actingAs($this->crearUsuario('coordinador'));
        $this->get('/inicio')->assertOk()->assertDontSee($aviso);
    }

    public function test_envio_manual_va_al_correo_escrito_aplica_filtros_y_no_consume_pendientes(): void
    {
        $this->get('/historial-asistencia')->assertSee('Correo de destino')->assertSee('No, solo por esta vez');
        $mensajes = [];
        Event::listen(function (MessageSending $e) use (&$mensajes) {
            $mensajes[] = $e->message;
        });
        $datos = ['cantidad' => 1, 'destino' => 'destino@example.com', 'operacion' => (string) \Illuminate\Support\Str::uuid()];
        $url = '/historial-asistencia/correo?desde=2026-12-21&hasta=2026-12-21';
        $this->post($url, ['destino' => 'uno@example.com, dos@example.com'] + $datos)->assertSessionHasErrors('destino');
        $this->post($url, ['cantidad' => 0] + $datos)->assertSessionHasErrors('cantidad');
        $this->post($url, ['diario' => '0'] + $datos)->assertSessionHas('estado', 'Excel enviado a destino@example.com.');
        $this->assertNull(ScheduledReportConfig::actual()->correo);
        $this->post($url, $datos)->assertSessionHasErrors('correo');
        $this->assertCount(1, $mensajes);
        $this->assertSame('destino@example.com', $mensajes[0]->getTo()[0]->getAddress());
        $this->assertStringEndsWith('.xlsx', $this->adjuntos($mensajes[0])[0]->getFilename());
        $this->assertNotNull($this->jornada->fresh()->reporte_pendiente);
        $this->assertNull(ScheduledReportConfig::actual()->ultimo_dia);
        $this->get('/historial-asistencia?desde=2026-12-22')->assertSee('Enviar prueba');
        $this->post('/historial-asistencia/correo?desde=2026-12-22', [
            'cantidad' => 0, 'operacion' => (string) \Illuminate\Support\Str::uuid(),
        ] + $datos)->assertSessionHas('estado', 'Correo de prueba enviado a destino@example.com.');
        $this->assertCount(2, $mensajes);
        $this->assertSame([], $this->adjuntos($mensajes[1]));
        $this->actingAs($this->crearUsuario('coordinador'));
        $this->post($url, $datos)->assertForbidden();
    }

    public function test_el_correo_del_envio_manual_puede_quedar_para_el_diario(): void
    {
        $enviados = 0;
        Event::listen(function (MessageSending $e) use (&$enviados) {
            $enviados++;
        });
        $url = '/historial-asistencia/correo?desde=2026-12-21&hasta=2026-12-21';
        $datos = fn (array $mas = []) => $mas + ['cantidad' => 1, 'destino' => 'jefatura@example.com', 'diario' => '1',
            'operacion' => (string) \Illuminate\Support\Str::uuid()];

        // Sin la contraseña no se envía ni se guarda nada, y el diálogo vuelve a abrirse con lo escrito.
        $this->post($url, $datos())->assertSessionHasErrors('current_password');
        $this->from('/historial-asistencia')->followingRedirects()->post($url, $datos(['current_password' => 'incorrecta']))
            ->assertSee('data-abrir-al-cargar', false)->assertSee('value="jefatura@example.com"', false);
        $this->assertSame([0, null], [$enviados, ScheduledReportConfig::actual()->correo]);

        $this->post($url, $datos(['current_password' => 'clave-de-prueba']))
            ->assertSessionHas('estado', 'Excel enviado a jefatura@example.com. También lo recibirá todos los días a las 03:35.');
        $config = ScheduledReportConfig::actual();
        $this->assertSame([1, 'jefatura@example.com', true], [$enviados, $config->correo, $config->activo]);

        // Con un envío diario sin confirmar no se puede cambiar su destino, pero sí enviar una vez.
        $config->forceFill(['en_proceso' => ['inicio' => 'x', 'versiones' => []]])->save();
        $otro = ['destino' => 'otro@example.com', 'current_password' => 'clave-de-prueba'];
        $this->post($url, $datos($otro))->assertSessionHasErrors('diario');
        $this->post($url, $datos(['diario' => '0'] + $otro))->assertSessionHasNoErrors();
        $this->assertSame([2, 'jefatura@example.com'], [$enviados, ScheduledReportConfig::actual()->correo]);
    }

    public function test_recomienda_la_hora_posterior_al_cierre_del_ultimo_turno(): void
    {
        // Noche: extras hasta las 03:00 y 30 minutos de tolerancia.
        $noche = Turno::sole();
        $this->assertSame('03:35', ScheduledReportConfig::horaRecomendada()['hora']);
        $this->assertSame('03:35', ScheduledReportConfig::actual()->hora);
        $this->get('/configuracion/correo')->assertSee('data-usar-hora="03:35"', false)->assertSee('es Noche: extras hasta las 03:00, más 30 min');

        $dia = $this->crearTurnoDia($noche->empresa);
        $this->assertSame($noche->id, ScheduledReportConfig::horaRecomendada()['turno']->id);
        $noche->update(['tolerancia_min' => 47]);
        $this->assertSame('03:50', ScheduledReportConfig::horaRecomendada()['hora']);
        $noche->update(['extras_hasta' => null]);
        $this->assertSame('01:50', ScheduledReportConfig::horaRecomendada()['hora']);

        // Solo con turnos de día, el reporte puede salir al empezar el día siguiente.
        $noche->update(['activo' => false]);
        $this->assertSame('00:05', ScheduledReportConfig::horaRecomendada()['hora']);
        $dia->update(['activo' => false]);
        $this->assertNull(ScheduledReportConfig::horaRecomendada());
        $this->assertSame('06:00', ScheduledReportConfig::actual()->hora);

        // La hora ya elegida no cambia sola.
        ScheduledReportConfig::usarCorreo('jefatura@example.com', activar: true, hora: '08:15');
        $noche->update(['activo' => true]);
        $this->assertSame('08:15', ScheduledReportConfig::actual()->hora);
    }

    public function test_aviso_correo_de_recuperacion_hasta_confirmarlo(): void
    {
        config(['auth.recuperacion_correo' => true]);
        $this->get('/inicio')->assertSee('Agrega tu correo electrónico');
        $this->get('/cuenta')->assertSeeInOrder(['Correo de recuperación', 'Agrega y confirma', 'Cambiar contraseña']);
        $usuario = auth()->user();
        $usuario->email_pendiente = 'personal@example.com';
        $usuario->save();
        $this->get('/inicio')->assertSee('Abre el enlace');
        $usuario->email = $usuario->email_pendiente;
        $usuario->email_pendiente = null;
        $usuario->email_verified_at = now();
        $usuario->save();
        $this->get('/inicio')->assertDontSee('Recuperación de contraseña');
    }

    public function test_corregir_rechaza_horas_futuras(): void
    {
        CarbonImmutable::setTestNow($this->hora('2026-12-22 02:00'));

        $this->putJson("/jornadas/{$this->jornada->id}", [
            'ingreso' => '2026-12-21T17:05', 'salida' => '2026-12-22T13:00', 'extra' => null,
            'motivo' => 'Error de tipeo', 'password' => 'clave-de-prueba',
        ])->assertUnprocessable()->assertJsonPath('message', 'Esa hora todavía no ocurre.');
    }

    public function test_las_anuladas_se_ven_solo_con_su_filtro(): void
    {
        $this->postJson("/jornadas/{$this->jornada->id}/anular", ['password' => 'clave-de-prueba', 'motivo' => 'Otra persona'])->assertOk();

        $this->get('/historial-asistencia?estado=anulada')->assertOk()
            ->assertSee('Anulada')->assertSee('Otra persona')->assertDontSee('data-corregir=', false)
            ->assertViewHas('jornadas', fn ($jornadas) => $jornadas->total() === 1)
            ->assertViewHas('totales', ['jornadas' => 1, 'horas_extra' => 0, 'por_resolver' => 0]);
        foreach (['completa', 'incompleta', 'en_curso'] as $estado) {
            $this->get("/historial-asistencia?estado=$estado")->assertViewHas('jornadas', fn ($jornadas) => $jornadas->total() === 0);
        }
        $this->assertSame(1, app(ReporteAsistencia::class)->excel(['estado' => 'anulada'])
            ->getSheetByName('Registro Bruto')->getHighestDataRow() - 1);
    }
}
