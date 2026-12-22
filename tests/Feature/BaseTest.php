<?php

namespace Tests\Feature;

use Tests\TestCase;

class BaseTest extends TestCase
{
    public function test_env_example_no_contiene_secretos(): void
    {
        $env = file_get_contents(base_path('.env.example'));

        foreach (['APP_KEY', 'DB_PASSWORD', 'MAIL_PASSWORD'] as $clave) {
            $this->assertMatchesRegularExpression("/^{$clave}=[ \t]*(#.*)?\r?$/m", $env);
        }
    }

    public function test_vista_de_login_respeta_mayusculas(): void
    {
        // Windows ignora mayúsculas en rutas; el servidor Linux no.
        $this->assertContains('Auth', scandir(resource_path('views')));
        $this->assertStringContainsString(
            "view('Auth.login')",
            file_get_contents(app_path('Http/Controllers/Auth/LoginController.php'))
        );
        $this->get('/login')->assertOk();
    }

    public function test_rutas_no_estan_cacheadas(): void
    {
        $this->assertFalse($this->app->routesAreCached());
    }
}
