<?php

namespace Tests\Feature;

use App\Models\Trabajador;
use App\Models\Turno;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;

/** Todos los RUT se guardan como 12.345.678-5, también los anteriores a este formato. */
class FormatoRutTest extends TestCase
{
    use CreaAsistencia, RefreshDatabase;

    private Turno $dia;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dia = $this->crearTurnoDia($this->crearEmpresa());
        $this->actingAs($this->crearUsuario());
    }

    private function migracion(): object
    {
        return require database_path('migrations/2026_12_29_000000_dar_formato_a_los_rut.php');
    }

    /** Inserta sin pasar por el modelo, como quedó en las bases anteriores. */
    private function insertar(string $rut): int
    {
        return DB::table('trabajadores')->insertGetId([
            'empresa_id' => $this->dia->empresa_id, 'turno_id' => $this->dia->id, 'nombres' => 'Ana', 'apellidos' => 'Soto',
            'rut' => $rut, 'fecha_ingreso' => '2026-12-01', 'fecha_modificacion' => '2026-12-02 10:00:00',
        ]);
    }

    public function test_el_formulario_guarda_un_solo_formato_y_reconoce_duplicados(): void
    {
        $datos = ['empresa_id' => $this->dia->empresa_id, 'turno_id' => $this->dia->id, 'nombres' => 'Ana', 'apellidos' => 'Soto', 'fecha_ingreso' => '2026-12-01'];
        $this->postJson('/trabajadores', $datos + ['rut' => '213887130'])->assertCreated()->assertJsonPath('trabajador.rut', '21.388.713-0');
        $this->assertDatabaseHas('trabajadores', ['rut' => '21.388.713-0']);
        foreach (['21388713-0', '21.388.713-0', '213887130'] as $rut) {
            $this->postJson('/trabajadores', $datos + compact('rut'))->assertUnprocessable()->assertJsonValidationErrors('rut');
        }
    }

    public function test_el_modelo_da_formato_aunque_no_se_use_el_formulario(): void
    {
        $this->assertSame('21.388.713-0', $this->crearTrabajador($this->dia, '21388713-0')->fresh()->rut);
    }

    public function test_encuentra_y_marca_con_cualquier_formato(): void
    {
        $id = $this->crearTrabajador($this->dia, '21388713-0')->id;
        foreach (['21388713-0', '213887130', '21.388.713-0', '21.388', '388713', '8713-0'] as $texto) {
            $this->assertSame([$id], Trabajador::query()->buscar($texto)->pluck('id')->all(), "Texto: $texto");
        }

        // Las credenciales impresas antes de este formato contienen el RUT sin puntos.
        $this->travelTo($this->hora('2026-12-22 07:00'));
        $this->postJson(route('asistencia.registrar'), ['rut' => '21388713-0', 'origen' => 'qr', 'tipo' => 'ingreso'])->assertCreated();
    }

    public function test_la_migracion_convierte_los_rut_y_se_puede_revertir(): void
    {
        $ids = [$this->insertar('21388713-0'), $this->insertar('12345670-K'), $this->insertar('7654321-6'), $this->insertar('EXT-99')];
        $ruts = fn () => DB::table('trabajadores')->orderBy('id')->pluck('rut', 'id')->all();
        $nuevos = array_combine($ids, ['21.388.713-0', '12.345.670-K', '7.654.321-6', 'EXT-99']);

        $this->migracion()->up();
        $this->assertSame($nuevos, $ruts());
        $this->migracion()->up();
        $this->assertSame($nuevos, $ruts());
        $this->assertSame(4, DB::table('trabajadores')->where('fecha_modificacion', '2026-12-02 10:00:00')->count());

        $this->migracion()->down();
        $this->assertSame(array_combine($ids, ['21388713-0', '12345670-K', '7654321-6', 'EXT-99']), $ruts());
    }

    public function test_la_migracion_se_detiene_sin_cambios_si_dos_fichas_comparten_rut(): void
    {
        $this->insertar('12345678-5');
        $this->insertar('21388713-0');
        $this->insertar('213887130');
        try {
            $this->migracion()->up();
            $this->fail('La migración debía detenerse.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('21.388.713-0', $e->getMessage());
        }
        $this->assertSame(['12345678-5', '21388713-0', '213887130'], DB::table('trabajadores')->orderBy('id')->pluck('rut')->all());
    }
}
