<?php

namespace Tests\Feature;

use App\Models\Ajustes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;

class ConfiguracionTest extends TestCase
{
    use CreaAsistencia, RefreshDatabase;

    public function test_instalacion_vacia_configurable_con_ayuda_y_logo(): void
    {
        Storage::fake('local');
        $this->actingAs($this->crearUsuario());
        $this->get('/inicio')->assertOk()->assertSee('Preparar la aplicación')
            ->assertDontSee('Hay respaldos pendientes de revisión');
        $this->get('/mas')->assertOk()->assertSee('Usuarios y roles');
        $this->get('/configuracion')->assertOk()->assertSee('12 horas');
        $this->get('/ayuda')->assertOk()->assertSee('Primera configuración');
        $this->post('/configuracion', ['nombre' => 'Los Álamos', 'duracion_sesion' => 480,
            'logo' => UploadedFile::fake()->image('logo.png')])->assertSessionHasNoErrors();
        $this->assertFalse(Ajustes::firstOrFail()->recordarme);
        $this->get('/identidad/logo')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->post('/guia/finalizar')->assertRedirect('/inicio');
        $this->get('/inicio')->assertOk()->assertSee('Los Álamos')->assertDontSee('Preparar la aplicación');
        $this->get('/actividad')->assertOk()->assertSee('Configuración guardada');
        $this->get('/ayuda')->assertOk()->assertSee('Primera configuración');
    }

    public function test_coordinador_no_modifica_configuracion_ni_consulta_auditoria(): void
    {
        $this->actingAs($this->crearUsuario('coordinador'));
        $this->get('/ayuda')->assertOk()->assertDontSee('Primera configuración');
        foreach (['/configuracion', '/actividad', '/respaldos', '/mas'] as $uri) {
            $this->get($uri)->assertForbidden();
        }
        $this->post('/configuracion', ['nombre' => 'Otra'])->assertForbidden();
        $this->post('/guia/finalizar')->assertForbidden();
    }

    public function test_actividad_filtra_por_fecha_chilena_y_muestra_marcas_originales(): void
    {
        $this->travelTo($this->hora('2026-12-22 23:30'));
        $this->actingAs($this->crearUsuario());
        $turno = $this->crearTurnoNoche($this->crearEmpresa());
        $persona = $this->crearTrabajador($turno);
        app(\App\Asistencia\RegistrarMarca::class)->registrar($persona->rut, \App\Asistencia\TipoMarca::Ingreso,
            $this->hora('2026-12-22 17:04'), \App\Asistencia\OrigenMarca::Manual, auth()->id());
        \App\Support\Actividad::registrar('roles.editar', null, ['empresas' => ['antes' => [], 'despues' => []]]);
        $this->get('/actividad?fecha=2026-12-22')->assertOk()->assertSee('Marca extraordinaria')
            ->assertSee('17:04')->assertSee('Ingresado a mano')->assertDontSee($persona->rut);
        $this->get('/actividad?fecha=2026-12-23')->assertOk()->assertDontSee('17:04');
    }

    public function test_periodos_rapidos_mantienen_la_busqueda_y_usan_el_calendario_chileno(): void
    {
        $this->actingAs($this->crearUsuario());
        $this->travelTo($this->hora('2028-03-31 23:00'));
        foreach (['mes_anterior' => ['2028-02-01', '2028-02-29'], 'anio_anterior' => ['2027-01-01', '2027-12-31']] as $periodo => [$desde,$hasta]) {
            $this->get('/historial-asistencia?periodo='.$periodo.'&rut=Ana')->assertOk()->assertViewHas('filtros',
                fn ($f) => $f['desde'] === $desde && $f['hasta'] === $hasta && $f['rut'] === 'Ana');
        }
    }

    public function test_temporada_aplica_el_rango_y_preserva_filtros(): void
    {
        $this->actingAs($this->crearUsuario());
        $this->post('/temporadas', ['nombre' => 'Verano', 'desde' => '2026-12-01', 'hasta' => '2027-03-01'])->assertSessionHasNoErrors();
        $this->get('/historial-asistencia?temporada=1&rut=Ana')->assertOk()->assertViewHas('filtros',
            fn ($f) => $f['desde'] === '2026-12-01' && $f['hasta'] === '2027-03-01' && $f['rut'] === 'Ana');
        $this->post('/temporadas', ['nombre' => 'Invierno', 'desde' => '2027-03-01', 'hasta' => '2026-04-01'])->assertSessionHasErrors('hasta');
        $this->actingAs($this->crearUsuario('coordinador'))->post('/temporadas')->assertForbidden();
    }

    public function test_un_logo_que_no_sirve_explica_el_requisito(): void
    {
        $this->actingAs($this->crearUsuario());
        $mensaje = 'Usa una imagen PNG, JPG o WEBP de hasta 2 MB y 3000 × 3000 píxeles.';
        foreach ([UploadedFile::fake()->create('logo.xlsx', 10), UploadedFile::fake()->image('logo.png', 3001, 10), UploadedFile::fake()->image('logo.png')->size(2049)] as $logo) {
            $this->post('/configuracion', ['nombre' => 'Los Álamos', 'duracion_sesion' => 480, 'logo' => $logo])
                ->assertSessionHasErrors(['logo' => $mensaje]);
        }
    }
}
