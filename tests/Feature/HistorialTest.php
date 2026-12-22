<?php

namespace Tests\Feature;

use App\Asistencia\OrigenMarca;
use App\Asistencia\RegistrarMarca;
use App\Asistencia\TipoMarca;
use App\Models\Jornada;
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
            ->assertSeeInOrder(['Soto Pérez, Ana María', '21/12/2026', '17:05', '00:58', '01:55', 'Completa'])
            ->assertViewHas('totales', ['jornadas' => 1, 'completas' => 1, 'horas_extra' => 1, 'por_revisar' => 0]);
        $this->get('/historial-asistencia?estado=incompleta')->assertOk()->assertSee('No hay jornadas con estos filtros');
        $this->get('/historial-asistencia/tabla-asistencias')->assertRedirect('/historial-asistencia');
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
        $this->assertSame(2, $this->jornada->fresh()->horas_extra);
        $this->get('/historial-asistencia')->assertSee('Olvidó marcar');

        $this->putJson($url, array_merge($datos, ['password' => 'clave-de-prueba', 'salida' => null]))->assertUnprocessable()
            ->assertJsonPath('message', 'Falta la salida.');
    }

    public function test_anular_conserva_las_marcas_y_oculta_la_jornada(): void
    {
        $this->postJson("/jornadas/{$this->jornada->id}/anular", ['password' => 'clave-de-prueba', 'motivo' => 'Otra persona'])->assertOk();

        $this->assertTrue($this->jornada->fresh()->estaVacia());
        $this->assertSame(3, $this->jornada->marcas()->count());
        $this->get('/historial-asistencia')->assertSee('No hay jornadas con estos filtros');
    }

    public function test_coordinador_solo_consulta(): void
    {
        $this->actingAs($this->crearUsuario('coordinador'));

        $this->get('/historial-asistencia')->assertOk()->assertDontSee('Eliminar todo')->assertDontSee('Corregir');
        $this->putJson("/jornadas/{$this->jornada->id}", [])->assertForbidden();
        $this->get('/historial-asistencia/excel')->assertRedirect('/inicio');
    }

    public function test_descarga_excel_legible(): void
    {
        $r = $this->get('/historial-asistencia/excel?rut=12345678')->assertOk();
        $this->assertStringContainsString('.xlsx', $r->headers->get('content-disposition'));

        $archivo = tempnam(sys_get_temp_dir(), 'xls');
        file_put_contents($archivo, $r->streamedContent());
        $this->assertSame('12345678-5', IOFactory::load($archivo)->getSheetByName('Registro Bruto')->getCell('C2')->getValue());
        unlink($archivo);
        $this->get('/historial-asistencia/backup-completo')->assertOk();
    }

    public function test_eliminar_todo_exige_la_palabra(): void
    {
        $this->deleteJson('/historial-asistencia/eliminar-todo', ['clave' => 'eliminar'])->assertUnprocessable();
        $this->assertSame(1, Jornada::count());

        $this->deleteJson('/historial-asistencia/eliminar-todo', ['clave' => 'ELIMINAR'])->assertOk();
        foreach (['jornadas', 'marcas', 'correcciones'] as $tabla) {
            $this->assertSame(0, DB::table($tabla)->count(), $tabla);
        }
        $this->assertSame(1, DB::table('trabajadores')->count());
    }

    public function test_correo_diario_lleva_el_excel_y_borra_el_temporal(): void
    {
        config(['mail.reporte_destino' => 'destino@example.com']);
        $enviados = [];
        // El adjunto se lee al enviar, antes de que el comando borre el temporal.
        Event::listen(function (MessageSending $e) use (&$enviados) {
            $enviados[] = [$e->message->getTo()[0]->getAddress(), substr($e->message->getAttachments()[0]->getBody(), 0, 2)];
        });
        $this->artisan('app:send-scheduled-report')->assertSuccessful();

        $this->assertSame([['destino@example.com', 'PK']], $enviados);
        $this->assertSame([], File::glob(storage_path('app/temp/*.xlsx')));
    }

    public function test_corregir_rechaza_horas_futuras(): void
    {
        CarbonImmutable::setTestNow($this->hora('2026-12-22 02:00'));

        $this->putJson("/jornadas/{$this->jornada->id}", [
            'ingreso' => '2026-12-21T17:05', 'salida' => '2026-12-22T13:00', 'extra' => null,
            'motivo' => 'Error de tipeo', 'password' => 'clave-de-prueba',
        ])->assertUnprocessable()->assertJsonPath('message', 'Esa hora todavía no ocurre.');
    }
}
