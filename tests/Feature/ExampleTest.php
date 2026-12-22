<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_la_portada_pide_iniciar_sesion(): void
    {
        $response = $this->get('/');

        $response->assertRedirect('/login');
    }

    public function test_git_conserva_la_carpeta_de_cache_que_laravel_necesita(): void
    {
        $this->assertFileExists(base_path('bootstrap/cache/.gitignore'));
    }
}
