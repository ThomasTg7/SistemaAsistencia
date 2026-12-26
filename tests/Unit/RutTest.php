<?php

namespace Tests\Unit;

use App\Support\Rut;
use PHPUnit\Framework\TestCase;

class RutTest extends TestCase
{
    public function test_normaliza_formatos_de_credenciales_y_comprueba_el_digito(): void
    {
        foreach (['12.345.678-5', ' 123456785 ', '12345678-5'] as $lectura) {
            $rut = Rut::normalizar($lectura);
            $this->assertSame('12345678-5', $rut);
            $this->assertTrue(Rut::valido($rut));
        }
        $this->assertSame('12345678-K', Rut::normalizar('12.345.678-k'));
        $this->assertFalse(Rut::valido('12345678-0'));
    }
}
