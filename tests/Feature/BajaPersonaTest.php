<?php

namespace Tests\Feature;

use App\Asistencia\MarcaRechazada;
use App\Asistencia\OrigenMarca;
use App\Asistencia\RegistrarMarca;
use App\Asistencia\TableroTurnos;
use App\Asistencia\TipoMarca;
use App\Asistencia\TurnoVigente;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;

class BajaPersonaTest extends TestCase
{
    use CreaAsistencia, RefreshDatabase;

    public function test_baja_y_reingreso_conservan_la_persona_y_su_historial(): void
    {
        $empresa = $this->crearEmpresa();
        $turno = $this->crearTurnoNoche($empresa);
        $persona = $this->crearTrabajador($turno);
        $this->actingAs($this->crearUsuario());
        $this->travelTo($this->hora('2026-12-22 12:00'));
        $marcador = app(RegistrarMarca::class);
        $original = $marcador->registrar($persona->rut, TipoMarca::Ingreso, $this->hora('2026-12-21 17:00'), OrigenMarca::Qr)->jornada;
        $marcador->registrar($persona->rut, TipoMarca::Salida, $this->hora('2026-12-22 01:00'), OrigenMarca::Qr);

        $this->postJson("/trabajadores/{$persona->id}/baja")->assertOk();
        $this->get('/trabajadores')->assertDontSee($persona->nombre_completo);
        $this->get('/trabajadores?activo=inactivos')->assertSee($persona->nombre_completo);
        $this->get('/trabajadores?activo=todos')->assertSee($persona->nombre_completo);
        $this->get("/trabajadores/{$persona->id}/ficha")->assertSee('Lunes 21');
        $this->assertSame(2, $original->marcas()->count());

        $this->travelTo($this->hora('2026-12-24 16:45'));
        $this->postJson('/registro-asistencia', ['rut' => $persona->rut, 'tipo' => 'ingreso', 'origen' => 'qr'])
            ->assertUnprocessable()->assertJsonPath('message', 'El trabajador está inactivo.');
        $this->postJson("/trabajadores/{$persona->id}/reactivar", ['fecha_ingreso' => '2026-12-24'])->assertOk();

        $nueva = $marcador->registrar($persona->rut, TipoMarca::Ingreso, $this->hora('2026-12-24 17:00'), OrigenMarca::Qr)->jornada;
        $this->assertSame($persona->id, $nueva->trabajador_id);
        $this->assertSame($persona->rut, $persona->fresh()->rut);
        $this->assertSame([
            ['2026-12-01', '2026-12-22'],
            ['2026-12-24', null],
        ], $persona->periodosActividad()->orderBy('id')->get()->map(fn ($periodo) => [
            $periodo->fecha_ingreso->toDateString(), $periodo->fecha_retiro?->toDateString(),
        ])->all());
    }

    public function test_la_salida_faltante_avisa_sin_impedir_la_baja_ni_inventar_marcas(): void
    {
        $persona = $this->crearTrabajador($this->crearTurnoDia($this->crearEmpresa()));
        $this->actingAs($this->crearUsuario());
        $this->travelTo($this->hora('2026-12-23 12:00'));
        $jornada = app(RegistrarMarca::class)->registrar('123456785', TipoMarca::Ingreso, $this->hora('2026-12-22 07:00'), OrigenMarca::Rut)->jornada;
        $this->get("/trabajadores/{$persona->id}/ficha")->assertOk()->assertSee('Puedes confirmar la baja sin modificarlas');
        $this->postJson("/trabajadores/{$persona->id}/baja")->assertOk();
        $this->assertFalse($persona->fresh()->activo);
        $this->assertNull($jornada->fresh()->salida_at);
        $this->assertSame(1, $jornada->marcas()->count());
        $this->get('/inicio')->assertOk()->assertSee('Sin salida registrada');
        $this->get("/trabajadores/{$persona->id}/ficha")->assertOk()->assertSee('Confirmar reactivación');
    }

    public function test_solo_la_baja_de_empresa_exige_salida_y_ambas_confirman_cambios_futuros(): void
    {
        $empresa = $this->crearEmpresa();
        $noche = $this->crearTurnoNoche($empresa);
        $dia = $this->crearTurnoDia($empresa);
        $persona = $this->crearTrabajador($noche);
        $this->actingAs($this->crearUsuario());
        $this->travelTo($this->hora('2026-12-22 00:50'));
        $marcador = app(RegistrarMarca::class);
        $marcador->registrar($persona->rut, TipoMarca::Ingreso, $this->hora('2026-12-21 17:00'), OrigenMarca::Qr);
        $persona->cambiosTurno()->create(['fecha' => '2026-12-23', 'turno_id' => $dia->id]);
        $baja = "/trabajadores/{$persona->id}/baja";
        $desactivarEmpresa = "/configuracion-turnos/desactivar/{$empresa->id}";

        $this->postJson($baja)->assertConflict()->assertJsonPath('cambios_futuros', 1);
        $this->postJson($desactivarEmpresa)->assertConflict()->assertJsonStructure(['url_resolver']);
        $this->assertTrue($persona->fresh()->activo);
        $this->assertTrue($empresa->fresh()->is_active);

        $marcador->registrar($persona->rut, TipoMarca::Salida, $this->hora('2026-12-22 01:00'), OrigenMarca::Qr);
        foreach ([$baja, $desactivarEmpresa] as $url) {
            $this->postJson($url)->assertConflict()->assertJsonPath('cambios_futuros', 1);
        }
        $this->postJson($desactivarEmpresa, ['confirmar_cambios' => 1])->assertOk();
        $this->assertTrue(TurnoVigente::trabajadores($dia->fresh(), '2026-12-23')->isEmpty());
        $this->postJson("/configuracion-turnos/reactivar/{$empresa->id}")->assertOk();
        $this->postJson($baja, ['confirmar_cambios' => 1])->assertOk();
        $this->assertTrue(TurnoVigente::trabajadores($dia, '2026-12-23')->isEmpty());
        $this->assertArrayNotHasKey($persona->id, (new TableroTurnos($this->hora('2026-12-23 07:00')))->personas());
        $this->assertSame(1, $persona->cambiosTurno()->count());
    }

    public function test_registro_manual_respeta_los_periodos_de_la_persona_inactiva(): void
    {
        $persona = $this->crearTrabajador($this->crearTurnoDia($this->crearEmpresa()));
        $this->actingAs($this->crearUsuario());
        $this->travelTo($this->hora('2026-12-22 12:00'));
        $this->postJson("/trabajadores/{$persona->id}/baja")->assertOk();
        $marcador = app(RegistrarMarca::class);
        $momento = $this->hora('2026-12-21 07:00');
        $marcador->registrar($persona->rut, TipoMarca::Ingreso, $momento, OrigenMarca::Manual, 'admin', '2026-12-21', 'Regularización');
        $marcador->registrar($persona->rut, TipoMarca::Salida, $this->hora('2026-12-21 16:00'), OrigenMarca::Manual, 'admin', '2026-12-21', 'Regularización');

        $this->assertSame(2, $persona->jornadas()->sole()->marcas()->count());
        $this->expectException(MarcaRechazada::class);
        $marcador->registrar($persona->rut, TipoMarca::Ingreso, $this->hora('2026-12-23 07:00'), OrigenMarca::Manual, 'admin', '2026-12-23', 'Regularización');
    }
}
