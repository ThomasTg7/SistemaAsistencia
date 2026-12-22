<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CrearUsuarioTest extends TestCase
{
    use RefreshDatabase;

    private function crear(array $datos, string $clave = 'clave-larga', ?string $repetida = null)
    {
        return $this->artisan('usuario:crear', $datos + ['usuario' => 'jefa', 'nombre' => 'Jefa Uno'])
            ->expectsQuestion('Contraseña (mínimo 8 caracteres)', $clave)
            ->expectsQuestion('Repite la contraseña', $repetida ?? $clave);
    }

    public function test_crea_un_administrador_que_puede_entrar(): void
    {
        $this->crear([])->assertSuccessful()->run();

        $jefa = Usuario::sole();
        $this->assertTrue($jefa->isAdmin());
        $this->assertTrue(Hash::check('clave-larga', $jefa->password));
        $this->post('/login', ['usuario' => 'jefa', 'password' => 'clave-larga'])->assertRedirect('/inicio');
        $this->assertAuthenticatedAs($jefa);
    }

    public function test_rechaza_datos_invalidos(): void
    {
        $this->crear(['--rol' => 'jefe'])->assertFailed()->run();
        $this->crear([], 'corta')->assertFailed()->run();
        $this->crear([], 'clave-larga', 'clave-larga2')->assertFailed()->run();
        $this->assertSame(0, Usuario::count());

        $this->crear(['--rol' => 'coordinador'])->assertSuccessful()->run();
        $this->crear([])->expectsOutputToContain('ya está registrado')->assertFailed()->run();
        $this->assertSame(1, Usuario::count());
    }
}
