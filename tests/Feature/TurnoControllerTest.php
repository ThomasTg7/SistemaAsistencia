<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Turno;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;

class TurnoControllerTest extends TestCase
{
    use CreaAsistencia, RefreshDatabase;

    private Empresa $prize;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prize = $this->crearEmpresa();
        $this->actingAs($this->crearUsuario());
    }

    private function datos(array $cambios = []): array
    {
        return array_merge([
            'empresa_id' => $this->prize->id, 'nombre' => 'Noche',
            'hora_entrada' => '17:00', 'hora_salida' => '01:00', 'extras_hasta' => '03:00',
        ], $cambios);
    }

    public function test_crea_turno_noche_con_cuatro_datos(): void
    {
        $this->postJson('/turnos', $this->datos())->assertCreated();

        $turno = Turno::sole();
        $this->assertSame([30, 10, true], [$turno->tolerancia_min, $turno->margen_extra_min, $turno->activo]);
        $this->assertSame('Entra lunes 17:00, sale martes 01:00, extras hasta martes 03:00', $turno->descripcion());
    }

    public function test_describe_turno_dia_sin_extras(): void
    {
        $this->assertSame('Entra lunes 07:00, sale lunes 16:00, sin horas extra', $this->crearTurnoDia($this->prize)->descripcion());
    }

    public function test_coordinador_solo_puede_mirar(): void
    {
        $this->crearTurnoNoche($this->prize);
        $this->actingAs($this->crearUsuario('coordinador'));

        $this->postJson('/turnos', $this->datos(['nombre' => 'Otro']))->assertForbidden();
        $this->post('/turnos', $this->datos(['nombre' => 'Otro']))->assertRedirect('/inicio');
        $this->assertSame(1, Turno::count());
        $this->get('/configuracion-turnos')->assertOk()->assertSee('Noche')->assertDontSee('Agregar turno');
    }

    public function test_nombre_repetido_solo_se_rechaza_en_la_misma_empresa(): void
    {
        $this->crearTurnoNoche($this->prize);

        $this->postJson('/turnos', $this->datos())->assertUnprocessable()
            ->assertJsonPath('errors.nombre.0', 'Ya existe un turno con ese nombre en la empresa.');
        $this->postJson('/turnos', $this->datos(['empresa_id' => $this->crearEmpresa('Otra')->id]))->assertCreated();
    }

    public function test_rechaza_horarios_imposibles(): void
    {
        $this->postJson('/turnos', $this->datos(['hora_salida' => '17:00', 'extras_hasta' => null]))->assertUnprocessable()
            ->assertJsonPath('errors.hora_salida.0', 'La entrada y la salida no pueden ser iguales.');
        $this->postJson('/turnos', $this->datos(['hora_entrada' => '07:00', 'hora_salida' => '06:00', 'extras_hasta' => null]))
            ->assertUnprocessable();
        $this->postJson('/turnos', $this->datos(['hora_entrada' => '']))->assertUnprocessable()
            ->assertJsonPath('errors.hora_entrada.0', 'El campo hora de entrada es obligatorio.');
        $this->assertSame(0, Turno::count());
    }

    public function test_edita_un_turno_y_puede_quitar_las_extras(): void
    {
        $turno = $this->crearTurnoNoche($this->prize);

        $this->putJson("/turnos/{$turno->id}", $this->datos(['extras_hasta' => null, 'tolerancia_min' => 15, 'margen_extra_min' => 0]))
            ->assertOk();

        $turno->refresh();
        $this->assertSame([null, 15, 0], [$turno->extras_hasta, $turno->tolerancia_min, $turno->margen_extra_min]);
    }

    public function test_copiar_omite_los_nombres_existentes(): void
    {
        $this->crearTurnoDia($this->prize);
        $this->crearTurnoNoche($this->prize);
        $otra = $this->crearEmpresa('Otra');
        $this->crearTurnoDia($otra);

        $this->postJson("/empresas/{$otra->id}/copiar-turnos", ['origen_id' => $this->prize->id])->assertOk()
            ->assertJsonPath('message', 'Se copió 1 turno. Se omitió 1 que ya existía.');
        $this->assertSame(['Día', 'Noche'], $otra->turnos()->orderBy('id')->pluck('nombre')->all());
        $this->assertSame('03:00', substr($otra->turnos()->where('nombre', 'Noche')->value('extras_hasta'), 0, 5));
    }

    public function test_no_desactiva_un_turno_con_trabajadores(): void
    {
        $turno = $this->crearTurnoNoche($this->prize);
        $ana = $this->crearTrabajador($turno);
        $luis = $this->crearTrabajador($turno, '11111111-1');

        $this->postJson("/turnos/{$turno->id}/estado")->assertUnprocessable()
            ->assertJsonPath('message', 'Reasigna 2 trabajadores antes de desactivar este turno.');

        $ana->update(['turno_id' => null]);
        $luis->update(['turno_id' => null]);
        $this->postJson("/turnos/{$turno->id}/estado")->assertOk();
        $this->assertFalse($turno->fresh()->activo);
        $this->postJson("/turnos/{$turno->id}/estado")->assertOk();
        $this->assertTrue($turno->fresh()->activo);
    }

    public function test_empresa_nueva_trae_turnos_dia_y_noche(): void
    {
        $this->postJson('/configuracion-turnos/crear-empresa', ['nombre_empresa' => 'Frutas Sur'])->assertCreated();

        $this->assertSame([
            'Entra lunes 07:00, sale lunes 16:00, sin horas extra',
            'Entra lunes 17:00, sale martes 01:00, extras hasta martes 03:00',
        ], Empresa::where('nombre', 'Frutas Sur')->sole()->turnos()->orderBy('id')->get()->map->descripcion()->all());
    }

    public function test_empresa_desactivada_se_puede_reactivar_desde_la_pantalla(): void
    {
        $this->postJson("/configuracion-turnos/desactivar/{$this->prize->id}")->assertOk();
        $this->get('/configuracion-turnos')->assertOk()->assertSee('Empresas desactivadas')->assertSee('Prize');
        $this->postJson("/configuracion-turnos/reactivar/{$this->prize->id}")->assertOk();
        $this->assertTrue($this->prize->fresh()->is_active);
    }

    public function test_no_desactiva_un_turno_con_cambios_pendientes(): void
    {
        $dia = $this->crearTurnoDia($this->prize);
        $noche = $this->crearTurnoNoche($this->prize);
        $ana = $this->crearTrabajador($dia);
        $hoy = CarbonImmutable::now('America/Santiago');
        $ana->cambiosTurno()->create(['fecha' => $hoy->subDays(2)->toDateString(), 'turno_id' => $noche->id]);
        $pendiente = $ana->cambiosTurno()->create(['fecha' => $hoy->addDay()->toDateString(), 'turno_id' => $noche->id]);

        $this->postJson("/turnos/{$noche->id}/estado")->assertUnprocessable()
            ->assertJsonPath('message', 'Reasigna 1 trabajador antes de desactivar este turno.');
        $pendiente->delete();
        $this->postJson("/turnos/{$noche->id}/estado")->assertOk();
    }
}
