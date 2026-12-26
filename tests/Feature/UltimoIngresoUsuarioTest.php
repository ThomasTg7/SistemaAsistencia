<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;

class UltimoIngresoUsuarioTest extends TestCase
{
    use CreaAsistencia, RefreshDatabase;

    public function test_muestra_el_ultimo_ingreso_con_la_hora_y_fecha_de_santiago(): void
    {
        $admin = $this->crearUsuario();
        $this->crearUsuario('coordinador');
        $this->actingAs($admin);

        foreach ([
            ['2026-01-15 02:30:00', '14/01/2026 · 23:30', '2026-01-14T23:30:00-03:00'],
            ['2026-07-15 02:30:00', '14/07/2026 · 22:30', '2026-07-14T22:30:00-04:00'],
        ] as [$utc, $horaLocal, $isoLocal]) {
            $admin->ultimo_ingreso_at = $utc;
            $admin->save();

            $this->get(route('usuarios.index'))->assertOk()
                ->assertSee($horaLocal)
                ->assertSee('datetime="'.$isoLocal.'"', false)
                ->assertSee('Sin ingresos');

            $this->assertDatabaseHas('usuarios', ['usuario' => $admin->usuario, 'ultimo_ingreso_at' => $utc]);
        }
    }
}
