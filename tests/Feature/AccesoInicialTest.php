<?php

namespace Tests\Feature;

use Tests\TestCase;

class AccesoInicialTest extends TestCase
{
    public function test_la_portada_pide_iniciar_sesion(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_git_conserva_la_carpeta_de_cache_que_laravel_necesita(): void
    {
        $this->assertFileExists(base_path('bootstrap/cache/.gitignore'));
    }
}
