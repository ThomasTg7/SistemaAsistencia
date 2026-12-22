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
}
