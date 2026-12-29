<?php

namespace Tests\Unit;

use App\Support\Rut;
use PHPUnit\Framework\TestCase;

class RutTest extends TestCase
{
    public function test_cualquier_escritura_termina_con_puntos_y_guion(): void
    {
        $formatos = [
            '21.388.713-0' => ['21388713-0', '213887130', '21.388.713-0', ' 21 388 713 0 ', '21.388.7130', '21388713–0', '021388713-0'],
            '12.345.670-K' => ['12.345.670-k', '12345670k', '12345670-K'],
            '7.654.321-6' => ['7654321-6', '76543216', '7.654.321-6', '07654321-6'],
        ];
        foreach ($formatos as $esperado => $lecturas) {
            foreach ($lecturas as $lectura) {
                $this->assertSame($esperado, Rut::normalizar($lectura), "Lectura: $lectura");
            }
            $this->assertTrue(Rut::valido($esperado));
        }
    }

    public function test_no_da_formato_a_lo_que_no_es_un_rut(): void
    {
        foreach (['', '123', '1234567-85', 'ABC', '123456789012'] as $texto) {
            $this->assertSame($texto, Rut::normalizar($texto));
        }
    }

    public function test_comprueba_el_digito_con_o_sin_puntos(): void
    {
        $this->assertTrue(Rut::valido('12345678-5'));
        $this->assertFalse(Rut::valido('12.345.678-0'));
    }
}
