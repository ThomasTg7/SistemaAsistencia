<?php

namespace Tests\Feature;

use App\Asistencia\OrigenMarca;
use App\Asistencia\RegistrarMarca;
use App\Asistencia\TipoMarca;
use DOMDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;

class FiltrosOperativosTest extends TestCase
{
    use CreaAsistencia, RefreshDatabase;

    public function test_personas_muestra_y_quita_filtros_adicionales_sin_perder_la_busqueda(): void
    {
        $empresa = $this->crearEmpresa();
        $turno = $this->crearTurnoDia($empresa);
        $this->crearTrabajador($turno);
        $this->travelTo($this->hora('2026-12-21 12:00'));
        $this->actingAs($this->crearUsuario('coordinador'));

        $resultado = $this->get(route('trabajadores.index', [
            'buscar_rut' => 'Ana', 'empresa_id' => $empresa->id, 'turno_id' => $turno->id,
            'activo' => 'todos', 'estado' => 'falta', 'fecha' => '2026-12-21',
        ]))->assertOk()
            ->assertSee('<details class="personas-filtros-detalle">', false)
            ->assertSee('Ana María Soto Pérez')
            ->assertSee('Quitar filtro Actividad · Todos')
            ->assertSee('Quitar filtro Empresa · Prize')
            ->assertSee('Quitar filtro Jornada del 21/12/2026')
            ->assertSee('Limpiar filtros');

        $this->get($this->enlaceParaQuitar($resultado, 'Turno · Día'))->assertOk()
            ->assertViewHas('filtros', fn (array $filtros) => $filtros['buscar_rut'] === 'Ana'
                && (int) $filtros['empresa_id'] === $empresa->id && $filtros['activo'] === 'todos'
                && $filtros['estado'] === 'falta' && $filtros['turno_id'] === null && $filtros['fecha'] === null);
    }

    public function test_historial_reconoce_la_temporada_y_permite_quitarla_sin_perder_otros_filtros(): void
    {
        $empresa = $this->crearEmpresa();
        $turno = $this->crearTurnoDia($empresa);
        $persona = $this->crearTrabajador($turno);
        app(RegistrarMarca::class)->registrar($persona->rut, TipoMarca::Ingreso, $this->hora('2026-12-21 07:05'), OrigenMarca::Qr);
        $temporada = DB::table('temporadas')->insertGetId([
            'nombre' => 'Cosecha de verano', 'desde' => '2026-12-01', 'hasta' => '2027-01-31',
        ]);
        $this->travelTo($this->hora('2026-12-22 12:00'));
        $this->actingAs($this->crearUsuario('coordinador'));

        $resultado = $this->get(route('historial.index', [
            'rut' => 'Ana', 'empresa_id' => $empresa->id, 'turno_id' => $turno->id,
            'temporada' => $temporada, 'sin_salida' => '1',
        ]))->assertOk()
            ->assertSee('Filtros activos')
            ->assertSee('Del 01/12/2026 al 31/01/2027')
            ->assertSee('Quitar filtro Sin salida')
            ->assertSee('name="temporada" value="'.$temporada.'"', false)
            ->assertSee('Limpiar filtros');

        $this->get($this->enlaceParaQuitar($resultado, 'Temporada · Cosecha de verano'))->assertOk()
            ->assertViewHas('filtros', fn (array $filtros) => $filtros['rut'] === 'Ana'
                && (int) $filtros['empresa_id'] === $empresa->id && (int) $filtros['turno_id'] === $turno->id
                && (bool) $filtros['sin_salida'] && !isset($filtros['desde']) && !isset($filtros['hasta']))
            ->assertDontSee('Quitar filtro Temporada');

        $this->get(route('historial.index'))->assertOk()
            ->assertViewHas('dia', '2026-12-21')
            ->assertDontSee('Filtros activos');
    }

    public function test_historial_distingue_un_rango_de_un_dia_predeterminado(): void
    {
        $this->actingAs($this->crearUsuario('coordinador'));
        $resultado = $this->get(route('historial.index', ['hasta' => '2026-12-21']))->assertOk()
            ->assertSee('Quitar filtro Hasta el 21/12/2026');

        $this->get($this->enlaceParaQuitar($resultado, 'Hasta el 21/12/2026'))->assertOk()
            ->assertViewHas('filtros', [])
            ->assertSee('Quitar filtro Todos los días');
    }

    private function enlaceParaQuitar(TestResponse $respuesta, string $etiqueta): string
    {
        $documento = new DOMDocument;
        $documento->loadHTML($respuesta->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        foreach ($documento->getElementsByTagName('a') as $enlace) {
            if ($enlace->getAttribute('aria-label') === 'Quitar filtro '.$etiqueta) {
                return $enlace->getAttribute('href');
            }
        }

        $this->fail('Falta el enlace para quitar '.$etiqueta);
    }
}
