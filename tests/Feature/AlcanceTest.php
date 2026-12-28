<?php

namespace Tests\Feature;

use App\Asistencia\OrigenMarca;
use App\Asistencia\RegistrarMarca;
use App\Asistencia\TipoMarca;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;

class AlcanceTest extends TestCase
{
    use CreaAsistencia, RefreshDatabase;

    private function limitar(array $permisos, int $empresa): Usuario
    {
        $rol = Rol::create(['nombre' => 'Informes']);
        $rol->reemplazarPermisos($permisos);
        $cuenta = $this->crearUsuario('coordinador');
        $cuenta->asignarRol($rol);
        $cuenta->todas_las_empresas = false;
        $cuenta->save();
        $cuenta->empresas()->attach($empresa);
        $this->actingAs($cuenta->fresh());

        return $cuenta;
    }

    public function test_acceso_por_empresa_y_empresa_original_de_cada_jornada(): void
    {
        $dia = $this->crearTurnoDia($this->crearEmpresa('Fundo Azul'));
        $otro = $this->crearTurnoDia($this->crearEmpresa('Fundo Rojo'));
        $ana = $this->crearTrabajador($dia);
        $otra = $this->crearTrabajador($otro, '11111111-1');
        $otra->update(['nombres' => 'Restringida']);
        foreach ([$ana, $otra] as $persona) {
            app(RegistrarMarca::class)->registrar($persona->rut, TipoMarca::Ingreso, $this->hora('2026-12-16 07:05'), OrigenMarca::Qr);
            app(RegistrarMarca::class)->registrar($persona->rut, TipoMarca::Salida, $this->hora('2026-12-16 16:05'), OrigenMarca::Qr);
        }
        $jornada = $ana->jornadas()->firstOrFail();
        $ana->update(['empresa_id' => $otro->empresa_id, 'turno_id' => $otro->id]);
        $this->limitar(['historial.ver', 'historial.exportar'], $dia->empresa_id);
        $this->get('/inicio')->assertOk()->assertDontSee('Marcar asistencia')->assertDontSee('Personas');
        $this->get('/historial-asistencia?rut=soto')->assertOk()->assertSee('Ana María')->assertDontSee('Fundo Rojo')->assertDontSee('Restringida');
        foreach (['/trabajadores', '/registro-asistencia', '/usuarios', '/configuracion-turnos'] as $ruta) {
            $this->get($ruta)->assertForbidden();
        }
        $this->putJson("/jornadas/{$jornada->id}")->assertForbidden();
        $this->postJson("/jornadas/{$jornada->id}/anular")->assertForbidden();
        $this->get('/historial-asistencia/excel?empresa_id='.$otro->empresa_id)->assertNotFound();
        $archivo = tempnam(sys_get_temp_dir(), 'alc');
        try {
            file_put_contents($archivo, $this->get('/historial-asistencia/excel')->assertOk()->streamedContent());
            $hoja = IOFactory::load($archivo)->getSheetByName('Registro Bruto');
            $this->assertSame(2, $hoja->getHighestRow());
            $this->assertSame('Fundo Azul', $hoja->getCell('D2')->getValue());
        } finally {
            unlink($archivo);
        }
    }

    public function test_el_rol_de_marcaje_no_recibe_el_directorio_ni_historial(): void
    {
        $dia = $this->crearTurnoDia($this->crearEmpresa('Fundo Azul'));
        $otro = $this->crearTurnoDia($this->crearEmpresa('Fundo Rojo'));
        $persona = $this->crearTrabajador($otro);
        $this->limitar(['asistencia.marcar'], $dia->empresa_id);
        $this->get('/registro-asistencia')->assertOk()->assertDontSee('Fundo Rojo')->assertDontSee('Registro manual')->assertDontSee('Ver quién falta');
        $this->postJson('/registro-asistencia', ['tipo' => 'ingreso', 'origen' => 'qr', 'rut' => $persona->rut])
            ->assertUnprocessable()->assertJsonPath('message', 'Trabajador no encontrado.');
        $this->getJson('/asistencia/faltantes?tipo=ingreso&turno_id='.$otro->id)->assertForbidden();
        $this->get('/historial-asistencia')->assertForbidden();
        $this->assertDatabaseCount('marcas', 0);
    }

    public function test_consulta_de_faltantes_sin_acceso_al_directorio(): void
    {
        $this->travelTo($this->hora('2026-12-22 08:00'));
        $dia = $this->crearTurnoDia($this->crearEmpresa('Azul'));
        $persona = $this->crearTrabajador($dia);
        $otra = $this->crearTrabajador($this->crearTurnoDia($this->crearEmpresa('Roja')), '11111111-1');
        $otra->update(['nombres' => 'Restringida']);
        $this->limitar(['asistencia.faltantes'], $dia->empresa_id);
        $this->get('/inicio')->assertOk()->assertSee($persona->nombre_completo)->assertDontSee('Restringida')->assertDontSee($persona->rut);
        $this->get('/registro-asistencia')->assertForbidden();
        $this->get('/trabajadores')->assertForbidden();
    }

    public function test_turnos_limitados_tampoco_pueden_copiar_ni_crear_fuera_del_alcance(): void
    {
        $a = $this->crearEmpresa('Azul');
        $b = $this->crearEmpresa('Roja');
        $this->limitar(['turnos.ver', 'turnos.gestionar'], $a->id);
        $this->postJson("/empresas/{$a->id}/copiar-turnos", ['origen_id' => $b->id])->assertNotFound();
        $this->postJson('/turnos', ['empresa_id' => $b->id])->assertNotFound();
        $this->postJson('/configuracion-turnos/crear-empresa', ['nombre_empresa' => 'Verde'])->assertForbidden();
    }
}
