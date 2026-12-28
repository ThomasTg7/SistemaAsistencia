<?php

namespace Tests\Feature;

use App\Asistencia\OrigenMarca;
use App\Asistencia\RegistrarMarca;
use App\Asistencia\TipoMarca;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;

class ReinicioTest extends TestCase
{
    use CreaAsistencia, RefreshDatabase;

    private const URL = '/configuracion/borrar';

    private function preparar(string $alcance): array
    {
        $admin = $this->crearUsuario();
        $this->actingAs($admin);
        $this->travelTo($this->hora('2026-12-23 12:00'));
        $empresa = $this->crearEmpresa();
        $turno = $this->crearTurnoDia($empresa);
        $persona = $this->crearTrabajador($turno);
        $admin->empresas()->attach($empresa);
        $persona->cambiosTurno()->create(['fecha' => '2026-12-24', 'turno_id' => $turno->id]);
        $jornada = app(RegistrarMarca::class)->registrar($persona->rut, TipoMarca::Ingreso,
            $this->hora('2026-12-22 07:00'), OrigenMarca::Qr)->jornada;
        DB::table('correcciones')->insert(['jornada_id' => $jornada->id, 'campo' => 'nota', 'motivo' => 'Prueba', 'usuario' => 'admin']);
        DB::table('temporadas')->insert(['nombre' => 'Verano', 'desde' => '2026-12-01', 'hasta' => '2027-03-01']);
        DB::table('ajustes')->insert(['id' => 1, 'nombre' => 'Demo']);
        DB::table('respaldos')->insert(['origen' => 'manual', 'estado' => 'verificado', 'inicio' => now()]);
        $this->get('/configuracion')->assertOk()->assertSee('Revisar datos a borrar');
        $revision = $this->get(self::URL.'?alcance='.$alcance)->assertOk()->assertSee('Borrar definitivamente')->viewData('token');
        $this->assertDatabaseCount('marcas', 1);

        return ['revision' => $revision, 'confirmacion' => 'BORRAR', 'current_password' => 'clave-de-prueba'];
    }

    public static function alcances(): array
    {
        return [['asistencias', 1, 1], ['personas', 0, 1], ['operacion', 0, 0]];
    }

    #[DataProvider('alcances')]
    public function test_solo_elimina_lo_revisado(string $alcance, int $personas, int $empresas): void
    {
        $datos = $this->preparar($alcance);
        $this->post(self::URL, $datos)->assertRedirect('/configuracion')->assertSessionHasNoErrors();
        foreach (['correcciones', 'marcas', 'jornadas'] as $tabla) {
            $this->assertDatabaseCount($tabla, 0);
        }
        foreach (['trabajadores', 'cambios_turno', 'periodos_actividad'] as $tabla) {
            $this->assertDatabaseCount($tabla, $personas);
        }
        foreach (['turnos', 'empresas', 'temporadas', 'empresa_usuario'] as $tabla) {
            $this->assertDatabaseCount($tabla, $empresas);
        }
        $this->assertDatabaseHas('usuarios', ['usuario' => 'admin']);
        $this->assertDatabaseHas('ajustes', ['nombre' => 'Demo']);
        $this->assertDatabaseCount('respaldos', 1);
        $this->assertDatabaseHas('actividad', ['accion' => 'Reinicio de operación']);
        $this->post(self::URL, $datos)->assertSessionHasErrors('revision');
    }

    public function test_exige_administracion_contrasena_confirmacion_y_revision_vigente(): void
    {
        $datos = $this->preparar('operacion');
        $this->post(self::URL, ['current_password' => 'incorrecta'] + $datos)->assertSessionHasErrors('current_password');
        $this->post(self::URL, ['confirmacion' => 'NO'] + $datos)->assertSessionHasErrors('confirmacion');
        $this->travel(11)->minutes();
        $this->post(self::URL, $datos)->assertSessionHasErrors('revision');
        $this->actingAs($this->crearUsuario('coordinador'));
        $this->get(self::URL.'?alcance=operacion')->assertForbidden();
        $this->post(self::URL, $datos)->assertForbidden();
        $this->assertDatabaseCount('marcas', 1);
    }

    public function test_revierte_el_borrado_si_cambian_las_cantidades(): void
    {
        $datos = $this->preparar('operacion');
        $this->crearEmpresa('Otra');
        $this->post(self::URL, $datos)->assertSessionHasErrors('revision');
        $this->assertDatabaseCount('empresas', 2);
        $this->assertDatabaseCount('trabajadores', 1);
        $this->assertDatabaseCount('marcas', 1);
        $this->assertDatabaseCount('correcciones', 1);
    }
}
