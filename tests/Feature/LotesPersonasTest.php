<?php

namespace Tests\Feature;

use App\Asistencia\OrigenMarca;
use App\Asistencia\RegistrarMarca;
use App\Asistencia\TipoMarca;
use App\Models\Rol;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;

class LotesPersonasTest extends TestCase
{
    use CreaAsistencia, RefreshDatabase;

    public function test_la_seleccion_completa_vuelve_a_aplicar_filtros_y_conserva_el_historial(): void
    {
        $empresa = $this->crearEmpresa();
        $turno = $this->crearTurnoDia($empresa);
        $ana = $this->crearTrabajador($turno);
        $luis = $this->crearTrabajador($turno, '11111111-1');
        $otra = $this->crearTrabajador($this->crearTurnoDia($this->crearEmpresa('Otra')), '22222222-2');
        $this->actingAs($this->crearUsuario());
        $this->travelTo($this->hora('2026-12-22 17:00'));
        $marcador = app(RegistrarMarca::class);
        $jornada = $marcador->registrar($ana->rut, TipoMarca::Ingreso, $this->hora('2026-12-22 07:00'), OrigenMarca::Qr)->jornada;
        $marcador->registrar($ana->rut, TipoMarca::Salida, $this->hora('2026-12-22 16:00'), OrigenMarca::Qr);

        $confirmacion = $this->postJson(route('trabajadores.lotes.vista'), [
            'accion' => 'baja', 'seleccion' => 'todos', 'filtros' => ['empresa_id' => $empresa->id, 'activo' => 'activos'],
        ])->assertOk()->assertJsonPath('cantidad', 2)->json('confirmacion');
        $this->postJson(route('trabajadores.lotes.confirmar'), compact('confirmacion'))->assertOk();
        $this->assertFalse($ana->fresh()->activo);
        $this->assertFalse($luis->fresh()->activo);
        $this->assertTrue($otra->fresh()->activo);
        $this->assertSame(2, $jornada->marcas()->count());
        $this->postJson(route('trabajadores.lotes.confirmar'), compact('confirmacion'))->assertUnprocessable();

        $confirmacion = $this->postJson(route('trabajadores.lotes.vista'), [
            'accion' => 'reactivar', 'seleccion' => 'marcados', 'ids' => [$ana->id, $luis->id], 'fecha_ingreso' => '2026-12-23',
        ])->assertOk()->json('confirmacion');
        $this->postJson(route('trabajadores.lotes.confirmar'), compact('confirmacion'))->assertOk();
        $this->assertTrue($ana->fresh()->activo);
        $this->assertTrue($luis->fresh()->activo);
        $this->assertSame(2, $ana->periodosActividad()->count());
    }

    public function test_el_lote_avisa_sin_exigir_salida_y_se_puede_confirmar_si_alguien_marca_ingreso(): void
    {
        $turno = $this->crearTurnoDia($this->crearEmpresa());
        $ana = $this->crearTrabajador($turno);
        $luis = $this->crearTrabajador($turno, '11111111-1');
        $this->actingAs($this->crearUsuario());
        $this->travelTo($this->hora('2026-12-22 10:00'));
        $marcador = app(RegistrarMarca::class);
        $marcador->registrar($ana->rut, TipoMarca::Ingreso, $this->hora('2026-12-22 07:00'), OrigenMarca::Qr);
        $datos = ['accion' => 'baja', 'seleccion' => 'marcados', 'ids' => [$ana->id, $luis->id]];
        $confirmacion = $this->postJson(route('trabajadores.lotes.vista'), $datos)->assertOk()
            ->assertJsonPath('personas_sin_salida', 1)->assertJsonPath('conflictos', [])->json('confirmacion');
        $marcador->registrar($luis->rut, TipoMarca::Ingreso, $this->hora('2026-12-22 07:10'), OrigenMarca::Qr);
        $this->postJson(route('trabajadores.lotes.confirmar'), compact('confirmacion'))->assertOk();
        foreach ([$ana, $luis] as $persona) {
            $this->assertFalse($persona->fresh()->activo);
            $this->assertNull($persona->jornadas()->sole()->salida_at);
        }
    }

    public function test_un_conflicto_nuevo_impide_aplicar_cualquier_fila_del_lote(): void
    {
        $empresa = $this->crearEmpresa();
        $turno = $this->crearTurnoNoche($empresa);
        $ana = $this->crearTrabajador($turno);
        $luis = $this->crearTrabajador($turno, '11111111-1');
        $this->actingAs($this->crearUsuario());
        $this->travelTo($this->hora('2026-12-22 00:50'));

        $datos = ['accion' => 'baja', 'seleccion' => 'marcados', 'ids' => [$ana->id, $luis->id]];
        $confirmacion = $this->postJson(route('trabajadores.lotes.vista'), $datos)->assertOk()->json('confirmacion');
        $this->postJson("/trabajadores/{$luis->id}/baja")->assertOk();
        $this->postJson(route('trabajadores.lotes.confirmar'), compact('confirmacion'))->assertConflict();
        $this->assertTrue($ana->fresh()->activo);
        $this->assertFalse($luis->fresh()->activo);
        $this->postJson(route('trabajadores.lotes.vista'), $datos)->assertOk()->assertJsonPath('confirmacion', null)
            ->assertJsonPath('conflictos.0.id', $luis->id);
    }

    public function test_el_alcance_y_los_permisos_se_aplican_incluso_a_credenciales(): void
    {
        $a = $this->crearEmpresa();
        $ana = $this->crearTrabajador($this->crearTurnoDia($a));
        $luis = $this->crearTrabajador($this->crearTurnoDia($this->crearEmpresa('Otra')), '11111111-1');
        $rol = Rol::create(['nombre' => 'Credenciales']);
        $rol->reemplazarPermisos(['personas.ver', 'personas.credenciales']);
        $usuario = $this->crearUsuario('coordinador');
        $usuario->asignarRol($rol);
        $usuario->todas_las_empresas = false;
        $usuario->save();
        $usuario->empresas()->attach($a);
        $this->actingAs($usuario);

        $datos = ['accion' => 'imprimir', 'seleccion' => 'marcados', 'ids' => [$ana->id, $luis->id]];
        $this->postJson(route('trabajadores.lotes.vista'), $datos)->assertNotFound();
        $datos['ids'] = [$ana->id];
        $this->postJson(route('trabajadores.lotes.vista'), ['accion' => 'baja'] + $datos)->assertForbidden();
        $confirmacion = $this->postJson(route('trabajadores.lotes.vista'), $datos)->assertOk()->json('confirmacion');
        $this->post(route('trabajadores.lotes.confirmar'), compact('confirmacion'))->assertOk()
            ->assertSee($ana->rut)->assertDontSee($luis->rut)->assertSee('Imprimir credenciales');
        $this->assertDatabaseHas('actividad', ['accion' => 'personas.credenciales.imprimir', 'empresa_id' => $a->id]);

        $confirmacion = $this->postJson(route('trabajadores.lotes.vista'), ['accion' => 'descargar'] + $datos)->assertOk()->json('confirmacion');
        $this->post(route('trabajadores.lotes.confirmar'), compact('confirmacion'))->assertDownload('credenciales-qr.zip');
    }

    public function test_cambios_de_turno_y_traslado_piden_confirmacion_y_conservan_el_origen(): void
    {
        $empresa = $this->crearEmpresa();
        $dia = $this->crearTurnoDia($empresa);
        $noche = $this->crearTurnoNoche($empresa);
        $ana = $this->crearTrabajador($dia);
        $luis = $this->crearTrabajador($dia, '11111111-1');
        $destino = $this->crearTurnoNoche($this->crearEmpresa('Destino'));
        $this->actingAs($this->crearUsuario());
        $this->travelTo($this->hora('2026-12-22 00:50'));
        $base = ['seleccion' => 'marcados', 'ids' => [$ana->id, $luis->id]];

        $confirmacion = $this->postJson(route('trabajadores.lotes.vista'), [
            'accion' => 'turno_habitual', 'turno_id' => $noche->id,
        ] + $base)->assertOk()->json('confirmacion');
        $this->postJson(route('trabajadores.lotes.confirmar'), compact('confirmacion'))->assertOk();
        $this->assertSame($noche->id, $ana->fresh()->turno_id);
        $this->assertSame($noche->id, $luis->fresh()->turno_id);

        $confirmacion = $this->postJson(route('trabajadores.lotes.vista'), [
            'accion' => 'turno_fecha', 'turno_id' => $dia->id, 'fecha' => '2026-12-23',
        ] + $base)->assertOk()->json('confirmacion');
        $this->postJson(route('trabajadores.lotes.confirmar'), compact('confirmacion'))->assertOk();
        $this->assertSame($dia->id, $ana->cambiosTurno()->sole()->turno_id);

        $confirmacion = $this->postJson(route('trabajadores.lotes.vista'), [
            'accion' => 'trasladar', 'empresa_id' => $destino->empresa_id, 'turno_id' => $destino->id,
        ] + $base)->assertOk()->assertJsonPath('cambios_futuros', 2)->json('confirmacion');
        $this->assertSame($empresa->id, $ana->fresh()->empresa_id);
        $this->postJson(route('trabajadores.lotes.confirmar'), compact('confirmacion'))->assertOk();
        $this->assertSame($destino->empresa_id, $ana->fresh()->empresa_id);
        $this->assertSame($destino->empresa_id, $luis->fresh()->empresa_id);
        $this->assertSame(0, $ana->cambiosTurno()->count());
        $this->assertDatabaseHas('actividad', ['accion' => 'personas.trasladar', 'empresa_id' => $destino->empresa_id]);
    }

    public function test_el_lote_rechaza_el_turno_habitual_y_fechas_de_reingreso_lejanas(): void
    {
        $dia = $this->crearTurnoDia($this->crearEmpresa());
        $ana = $this->crearTrabajador($dia);
        $this->actingAs($this->crearUsuario());
        $this->travelTo($this->hora('2026-12-22 10:00'));
        $base = ['seleccion' => 'marcados', 'ids' => [$ana->id]];

        $this->postJson(route('trabajadores.lotes.vista'), ['accion' => 'turno_fecha', 'turno_id' => $dia->id, 'fecha' => '2026-12-23'] + $base)
            ->assertOk()->assertJsonPath('confirmacion', null)
            ->assertJsonPath('conflictos.0.mensaje', 'Ese ya es su turno habitual.');
        $this->postJson(route('trabajadores.lotes.vista'), ['accion' => 'reactivar', 'fecha_ingreso' => '2062-12-29'] + $base)
            ->assertUnprocessable()->assertJsonValidationErrorFor('fecha_ingreso');
    }
}
