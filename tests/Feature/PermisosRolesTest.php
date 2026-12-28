<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Rol;
use App\Models\Usuario;
use App\Support\CatalogoPermisos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PermisosRolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_instala_solo_roles_protegidos_y_deniega_permisos_desconocidos(): void
    {
        $admin = $this->cuenta('admin', 'admin');
        $coordinador = $this->cuenta('coordinacion');
        $this->assertSame(['Administración', 'Coordinador'], Rol::orderBy('id')->pluck('nombre')->all());

        foreach (CatalogoPermisos::claves() as $clave) {
            $this->assertTrue($admin->can($clave), $clave);
            $this->assertSame(in_array($clave, CatalogoPermisos::COORDINADOR, true), $coordinador->can($clave), $clave);
        }

        $this->assertFalse($admin->can('permiso.no_definido'));
        $this->assertTrue($admin->can('administrar'));
        $this->assertFalse($coordinador->can('administrar'));
    }

    public function test_un_alcance_limitado_vacio_no_da_acceso_a_empresas_nuevas(): void
    {
        $cuenta = $this->cuenta('recepcion');
        $cuenta->todas_las_empresas = false;
        $cuenta->save();
        $empresa = Empresa::create(['nombre' => 'Fundo Norte']);
        $otraEmpresa = Empresa::create(['nombre' => 'Fundo Sur']);

        $this->assertSame([], $cuenta->empresasPermitidas());
        $this->assertFalse($cuenta->empresaPermitida($empresa->id));
        $cuenta->empresas()->attach($empresa->id);
        $this->assertSame([$empresa->id], $cuenta->empresasPermitidas());
        $this->assertFalse($cuenta->empresaPermitida($otraEmpresa->id));
        $this->assertNull($this->cuenta('global')->empresasPermitidas());
    }

    public function test_gestiona_delegacion_y_protege_roles_y_cuentas(): void
    {
        $admin = $this->cuenta('admin', 'admin');
        $coordinador = $this->cuenta('otro');
        $this->get(route('usuarios.index'))->assertRedirect(route('login'));
        $this->actingAs($coordinador)->get(route('roles.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('usuarios.index'))->assertOk();
        $this->get(route('cuenta'))->assertSee('Usuarios');
        $this->get(route('usuarios.create'))->assertOk()->assertSee('Solo las seleccionadas');
        $this->get(route('roles.create', ['duplicar' => Rol::where('clave', 'admin')->value('id')]))
            ->assertOk()->assertSee('Solo se copian las acciones delegables.');

        $this->post(route('roles.store'), ['nombre' => 'Informes', 'permisos' => ['historial.exportar']])
            ->assertSessionHasErrors('permisos');
        $this->post(route('roles.store'), ['nombre' => 'Informes', 'permisos' => ['administrar']])
            ->assertSessionHasErrors('permisos.0');
        $this->post(route('roles.store'), [
            'nombre' => '  Informes  campo  ', 'permisos' => ['historial.ver', 'historial.exportar'],
        ])->assertRedirect(route('roles.index'));
        $rol = Rol::where('nombre', 'Informes campo')->sole();
        $this->post(route('roles.store'), ['nombre' => 'informes CAMPO', 'permisos' => ['historial.ver']])
            ->assertSessionHasErrors('nombre');
        $datos = ['nombre' => 'Cuenta Informes', 'rol_id' => $rol->id, 'alcance' => 'seleccionadas'];
        $this->post(route('usuarios.store'), $datos + ['usuario' => 'informes'])
            ->assertSessionHasErrors('empresas');
        $empresa = Empresa::create(['nombre' => 'Fundo Norte']);
        $this->post(route('usuarios.store'), $datos + ['usuario' => 'informes', 'empresas' => [$empresa->id]])
            ->assertOk()->assertSee('Clave temporal');
        $cuenta = Usuario::findOrFail('informes');
        $this->assertTrue($cuenta->can('historial.exportar'));
        $this->assertFalse($cuenta->can('historial.corregir'));
        $this->assertTrue($coordinador->can('personas.crear'));
        $this->assertSame([$empresa->id], $cuenta->empresasPermitidas());
        $this->delete(route('roles.destroy', $rol))->assertSessionHasErrors('rol');
        $this->post(route('usuarios.estado'), ['usuario' => 'admin', 'activo' => false])->assertSessionHasErrors('cuenta');
        $this->put(route('usuarios.update'), $datos + ['usuario' => 'admin', 'empresas' => [$empresa->id]])
            ->assertSessionHasErrors('rol_id');
        $this->assertTrue($admin->fresh()->isAdmin());

        $this->put(route('roles.update', $rol), [
            'nombre' => $rol->nombre, 'permisos' => ['historial.ver'], 'confirmar_cambios' => true,
        ])->assertRedirect(route('roles.index'));
        $this->assertFalse($cuenta->fresh()->can('historial.exportar'));
        $this->assertDatabaseHas('usuarios', ['usuario' => 'informes', 'rol_id' => $rol->id]);
        $this->assertSame(0, DB::table('rol_permisos')->where('permiso', 'administrar')->count());
    }

    public function test_recepcion_se_asigna_sin_modificar_a_otros_coordinadores_y_se_puede_retirar(): void
    {
        $admin = $this->cuenta('admin', 'admin');
        $uno = $this->cuenta('primero');
        $dos = $this->cuenta('segundo');
        $base = Rol::where('clave', Rol::COORDINADOR)->sole();
        $this->actingAs($admin)->get(route('roles.create', ['duplicar' => $base->id]))
            ->assertOk()->assertViewHas('permisos', $base->permisos());
        $recepcion = array_values(array_diff($base->permisos(), ['personas.crear', 'historial.ver']));
        $this->post(route('roles.store'), ['nombre' => 'Recepción', 'permisos' => $recepcion])
            ->assertRedirect(route('roles.index'));
        $rol = Rol::where('nombre', 'Recepción')->sole();
        $datos = ['usuario' => $uno->usuario, 'nombre' => $uno->nombre, 'alcance' => 'todas'];
        $this->put(route('usuarios.update'), $datos + ['rol_id' => $rol->id])->assertSessionHasNoErrors();
        $this->actingAs($uno->fresh())->get(route('asistencia.index'))->assertOk();
        $this->get(route('trabajadores.index'))->assertOk()->assertDontSee('id="agregar-persona"', false);
        $this->postJson(route('trabajadores.store'))->assertForbidden();
        $this->get(route('historial.index'))->assertForbidden();
        $this->get(route('usuarios.index'))->assertForbidden();
        $this->actingAs($dos->fresh())->get(route('historial.index'))->assertOk();
        $this->get(route('trabajadores.index'))->assertOk()->assertSee('id="agregar-persona"', false);
        $this->actingAs($admin)->put(route('usuarios.update'), $datos + ['rol_id' => $base->id])->assertSessionHasNoErrors();
        $this->delete(route('roles.destroy', $rol))->assertRedirect(route('roles.index'));
        $this->assertDatabaseMissing('roles', ['id' => $rol->id]);
        $this->assertTrue($uno->fresh()->can('historial.ver'));
    }

    private function cuenta(string $usuario, string $tipo = 'coordinador'): Usuario
    {
        return Usuario::create([
            'usuario' => $usuario, 'nombre' => ucfirst($usuario), 'tipo_usuario' => $tipo, 'password' => 'clave-de-prueba',
        ]);
    }
}
