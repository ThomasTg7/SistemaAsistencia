<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;

class PaginasErrorTest extends TestCase
{
    use CreaAsistencia, RefreshDatabase;

    public function test_cada_error_se_explica_en_espanol_y_ofrece_volver(): void
    {
        config(['app.debug' => false]);
        foreach ([
            403 => 'No tienes permiso', 404 => 'No encontramos esta página', 419 => 'La página venció',
            429 => 'Demasiados intentos', 500 => 'Algo falló', 503 => 'Estamos actualizando',
        ] as $codigo => $texto) {
            Route::get("/prueba-$codigo", fn () => abort($codigo));
            $this->get("/prueba-$codigo")->assertStatus($codigo)->assertSee($texto)->assertSee('Volver al inicio');
        }
        Route::get('/prueba-falla', fn () => throw new RuntimeException('detalle interno'));
        $this->get('/prueba-falla')->assertStatus(500)->assertSee('Algo falló')->assertDontSee('detalle interno');
        $this->getJson('/prueba-falla')->assertStatus(500)->assertExactJson(['message' => 'Algo falló. Inténtalo de nuevo en unos minutos.']);
    }

    public function test_el_bloqueo_de_acceso_dice_cuanto_esperar(): void
    {
        $this->freezeTime();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['usuario' => 'ana', 'password' => 'mala']);
        }
        $this->post('/login', ['usuario' => 'ana', 'password' => 'mala'])->assertStatus(429)
            ->assertSee('Demasiados intentos')->assertSee('Espera 60 segundos');
    }

    public function test_los_formularios_reciben_mensajes_en_espanol(): void
    {
        $this->actingAs($this->crearUsuario('coordinador'));
        $this->postJson('/turnos')->assertForbidden()->assertJsonPath('message', 'No tienes permiso para hacer esto.');
        $this->getJson('/asistencia/faltantes?turno_id=999&tipo=ingreso')->assertNotFound()
            ->assertJsonPath('message', 'No se encontró lo que buscas. Actualiza la página.');

        Route::post('/prueba-limite', fn () => 'ok')->middleware(['web', 'throttle:1,1']);
        $this->postJson('/prueba-limite')->assertOk();
        $this->assertStringStartsWith('Demasiados intentos. Espera ', $this->postJson('/prueba-limite')->assertStatus(429)->json('message'));
    }

    public function test_un_motivo_propio_no_se_reemplaza(): void
    {
        Route::get('/prueba-motivo', fn () => abort(403, 'Cambia la clave temporal.'));
        $this->getJson('/prueba-motivo')->assertForbidden()->assertJsonPath('message', 'Cambia la clave temporal.');
    }
}
