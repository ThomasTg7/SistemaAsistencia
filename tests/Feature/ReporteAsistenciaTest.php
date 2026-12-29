<?php

namespace Tests\Feature;

use App\Asistencia\AdjuntoAsistencia;
use App\Asistencia\OrigenMarca;
use App\Asistencia\RegistrarMarca;
use App\Asistencia\ReporteAsistencia;
use App\Asistencia\TipoMarca;
use App\Models\Jornada;
use App\Models\Trabajador;
use App\Models\Turno;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;

class ReporteAsistenciaTest extends TestCase
{
    use CreaAsistencia, RefreshDatabase;

    private Turno $noche;

    private Trabajador $ana;

    protected function setUp(): void
    {
        parent::setUp();
        $this->noche = $this->crearTurnoNoche($this->crearEmpresa());
        $this->ana = $this->crearTrabajador($this->noche, fechaIngreso: '2026-11-01');
        CarbonImmutable::setTestNow($this->hora('2026-12-23 12:00'));
    }

    private function marcar(TipoMarca $tipo, string $hora, ?Trabajador $quien = null): Jornada
    {
        return app(RegistrarMarca::class)->registrar(($quien ?? $this->ana)->rut, $tipo, $this->hora($hora), OrigenMarca::Qr)->jornada;
    }

    private function noche(string $fecha, ?string $extra = null, ?Trabajador $quien = null): Jornada
    {
        $siguiente = CarbonImmutable::parse($fecha)->addDay()->toDateString();
        $this->marcar(TipoMarca::Ingreso, "$fecha 17:05", $quien);
        $j = $this->marcar(TipoMarca::Salida, "$siguiente 00:58", $quien);

        return $extra ? $this->marcar(TipoMarca::Extra, "$siguiente $extra", $quien) : $j;
    }

    private function hoja(string $nombre, array $filtros = []): Worksheet
    {
        return app(ReporteAsistencia::class)->excel($filtros)->getSheetByName($nombre);
    }

    /** @return list<list<string>> Filas con el texto que ve la persona, sin encabezado. */
    private function filas(Worksheet $hoja): array
    {
        return array_slice($hoja->toArray(formatData: true), 1);
    }

    public function test_tres_hojas(): void
    {
        $this->assertSame(
            ['Cuenta de asistencias', 'Registro Bruto', 'Hoja Optimizada'],
            app(ReporteAsistencia::class)->excel()->getSheetNames()
        );
    }

    public function test_registro_bruto(): void
    {
        $this->noche('2026-12-21', '02:55');

        $hoja = $this->hoja('Registro Bruto');
        $this->assertSame(['Nombres', 'Apellidos', 'RUT', 'Empresa', 'Turno', 'Fecha Turno', 'H. Ingreso', 'H. Salida', 'H. Extras', 'Horas Extras', 'Estado'],
            $hoja->toArray()[0]);
        $this->assertSame([['Ana María', 'Soto Pérez', '12.345.678-5', 'Prize', 'Noche', '21/12/2026', '17:05', '00:58', '02:55', '1', 'Completa']], $this->filas($hoja));
    }

    public function test_resumen_cuenta_dias_con_extra_por_mes(): void
    {
        $this->noche('2026-11-30', '01:55');
        $this->noche('2026-12-20', '02:55');
        $this->noche('2026-12-21', '01:55');
        $this->crearTrabajador($this->noche, '11111111-1');

        $filas = array_map(fn ($f) => array_slice($f, 2), $this->filas($this->hoja('Cuenta de asistencias')));
        $this->assertEqualsCanonicalizing([
            ['12.345.678-5', 'Prize', 'Noche', '2026', 'noviembre', '1', '1', '1'],
            ['12.345.678-5', 'Prize', 'Noche', '2026', 'diciembre', '2', '2', '2'],
            ['11.111.111-1', 'Prize', 'Noche', 'N/A', 'N/A', '0', '0', '0'],
        ], $filas);
    }

    public function test_hoja_optimizada(): void
    {
        $this->marcar(TipoMarca::Ingreso, '2026-12-21 17:05');

        $this->assertSame([['Ana María', 'Soto Pérez', '12.345.678-5', '21/12/2026', '1', '0', '0']], $this->filas($this->hoja('Hoja Optimizada')));
    }

    public function test_la_extra_es_uno_en_todas_las_hojas(): void
    {
        $this->noche('2026-12-21', '01:30');

        $libro = app(ReporteAsistencia::class)->excel();
        foreach (['Cuenta de asistencias' => 'J2', 'Registro Bruto' => 'J2', 'Hoja Optimizada' => 'G2'] as $nombre => $celda) {
            $this->assertSame(1, $libro->getSheetByName($nombre)->getCell($celda)->getValue(), $nombre);
        }
    }

    public function test_comenta_la_extra_marcada_antes_del_fin_del_turno_sin_cambiar_su_valor(): void
    {
        $anticipada = $this->noche('2026-12-20', '00:45')->loadCount('correcciones');
        $normal = $this->noche('2026-12-21', '01:00')->loadCount('correcciones');
        $texto = 'Extra marcada a las 00:45, 15 min antes del fin del turno (01:00). Revisar si corresponde.';
        $archivo = tempnam(sys_get_temp_dir(), 'prueba-');
        $zip = tempnam(sys_get_temp_dir(), 'prueba-');
        try {
            // Se lee el archivo guardado, que es lo que abre la persona. La jornada más reciente va primero.
            (new Xlsx(app(ReporteAsistencia::class)->excel()))->save($archivo);
            $libro = IOFactory::load($archivo);
            foreach (['Registro Bruto' => 'J', 'Hoja Optimizada' => 'G'] as $nombre => $columna) {
                $hoja = $libro->getSheetByName($nombre);
                $this->assertSame([$columna.'3'], array_keys($hoja->getComments()), $nombre);
                $this->assertSame($texto, $hoja->getComment($columna.'3')->getText()->getPlainText(), $nombre);
                $this->assertEquals([1, 1], [$hoja->getCell($columna.'2')->getValue(), $hoja->getCell($columna.'3')->getValue()], $nombre);
            }

            file_put_contents($zip, app(AdjuntoAsistencia::class)->generar(collect([$anticipada, $normal]), CarbonImmutable::now()));
            file_put_contents($archivo, file_get_contents("zip://$zip#Asistencia.xlsx"));
            $hoja = IOFactory::load($archivo)->getActiveSheet();
            $this->assertSame(['K2'], array_keys($hoja->getComments()));
            $this->assertSame($texto, $hoja->getComment('K2')->getText()->getPlainText());
            $this->assertEquals(1, $hoja->getCell('K2')->getValue());
        } finally {
            unlink($archivo);
            unlink($zip);
        }
    }

    public function test_la_migracion_deja_en_uno_las_extras_antiguas(): void
    {
        $pendiente = $this->noche('2026-12-20', '01:30');
        $normal = $this->noche('2026-12-21', '02:55');
        $sinExtra = $this->noche('2026-12-22');
        DB::table('jornadas')->update(['reporte_pendiente' => null]);
        DB::table('jornadas')->where('id', $pendiente->id)->update(['horas_extra' => 0, 'por_revisar' => true]);
        DB::table('jornadas')->where('id', $normal->id)->update(['horas_extra' => 2]);

        (require database_path('migrations/2026_12_29_010000_dejar_extras_en_uno.php'))->up();

        $this->assertSame([1, 1, 0], [$pendiente->fresh()->horas_extra, $normal->fresh()->horas_extra, $sinExtra->fresh()->horas_extra]);
        $this->assertNotNull($pendiente->fresh()->reporte_pendiente);
        $this->assertNull($normal->fresh()->reporte_pendiente);
        $this->assertDatabaseMissing('jornadas', ['por_revisar' => true]);
    }

    public function test_mil_cinco_jornadas_de_la_misma_fecha_sin_perder_ni_repetir(): void
    {
        $horario = $this->noche->horarioPara('2026-12-21');
        $trabajadores = $jornadas = [];
        foreach (range(1, 1005) as $i) {
            $trabajadores[] = ['id' => 1000 + $i, 'empresa_id' => $this->noche->empresa_id, 'turno_id' => $this->noche->id, 'nombres' => "N$i",
                'apellidos' => 'X', 'rut' => (10000000 + $i).'-0', 'fecha_ingreso' => '2026-12-01'];
            $jornadas[] = ['trabajador_id' => 1000 + $i, 'empresa_id' => $this->noche->empresa_id, 'turno_id' => $this->noche->id, 'fecha' => '2026-12-21',
                'inicio_programado' => $horario->inicio->utc()->toDateTimeString(), 'fin_programado' => $horario->fin->utc()->toDateTimeString(),
                'cierra_at' => $horario->ventanaTotal()->hasta->utc()->toDateTimeString(), 'tolerancia_min' => 30, 'margen_extra_min' => 10,
                'ingreso_at' => $horario->inicio->utc()->toDateTimeString()];
        }
        foreach (array_chunk($trabajadores, 200) as $lote) {
            DB::table('trabajadores')->insert($lote);
        }
        foreach (array_chunk($jornadas, 200) as $lote) {
            DB::table('jornadas')->insert($lote);
        }

        $ruts = array_column($this->filas($this->hoja('Registro Bruto')), 2);
        $this->assertCount(1005, $ruts);
        $this->assertCount(1005, array_unique($ruts));
    }

    public function test_sin_jornadas_genera_el_archivo_con_un_aviso(): void
    {
        $this->assertSame('No hay registros de asistencia para mostrar.', $this->hoja('Registro Bruto')->getCell('A2')->getValue());
    }

    public function test_un_nombre_que_parece_formula_queda_como_texto(): void
    {
        $this->ana->update(['nombres' => '=1+1']);
        $this->noche('2026-12-21');

        foreach (['Cuenta de asistencias', 'Registro Bruto', 'Hoja Optimizada'] as $nombre) {
            $celda = $this->hoja($nombre)->getCell('A2');
            $this->assertSame(['=1+1', DataType::TYPE_STRING], [$celda->getValue(), $celda->getDataType()], $nombre);
        }
    }

    public function test_filtros(): void
    {
        $luis = $this->crearTrabajador($this->crearTurnoNoche($this->crearEmpresa('Otra')), '11111111-1');
        $this->noche('2026-12-20');
        $this->noche('2026-12-21', quien: $luis);

        $ruts = fn (array $f) => app(ReporteAsistencia::class)->consulta($f)->get()->map(fn (Jornada $j) => $j->trabajador->rut)->all();
        $this->assertSame(['11.111.111-1', '12.345.678-5'], $ruts([]));
        $this->assertSame(['12.345.678-5'], $ruts(['empresa_id' => $this->noche->empresa_id]));
        $this->assertSame(['12.345.678-5'], $ruts(['turno_id' => $this->noche->id]));
        $this->assertSame(['12.345.678-5'], $ruts(['rut' => '12.345']));
        $this->assertSame(['11.111.111-1'], $ruts(['desde' => '2026-12-21']));
        $this->assertSame(['12.345.678-5'], $ruts(['hasta' => '2026-12-20']));
        $this->assertCount(1, $this->filas($this->hoja('Registro Bruto', ['rut' => '1111'])));
    }

    public function test_filtro_por_estado_coincide_con_el_estado_mostrado(): void
    {
        $turno = fn (string $rut) => $this->crearTrabajador($this->noche, $rut);
        $this->noche('2026-12-21');
        $this->marcar(TipoMarca::Ingreso, '2026-12-21 17:00', $turno('11111111-1'));
        $this->marcar(TipoMarca::Ingreso, '2026-12-22 17:00', $turno('22222222-2'));
        CarbonImmutable::setTestNow($ahora = $this->hora('2026-12-23 03:30'));

        foreach (['completa' => '12.345.678-5', 'incompleta' => '11.111.111-1', 'en_curso' => '22.222.222-2'] as $estado => $rut) {
            $j = app(ReporteAsistencia::class)->consulta(['estado' => $estado])->sole();
            $this->assertSame([$rut, $estado], [$j->trabajador->rut, $j->estado($ahora)->value]);
        }
    }

    public function test_busca_por_nombre_completo_en_cualquier_orden(): void
    {
        $this->noche('2026-12-21');

        foreach (['Ana', 'Ana Soto', 'Ana María Soto Pérez', 'Soto Pérez, Ana María'] as $texto) {
            $this->assertSame(1, app(ReporteAsistencia::class)->consulta(['rut' => $texto])->count(), $texto);
        }
        $this->assertSame(0, app(ReporteAsistencia::class)->consulta(['rut' => 'Ana Rojas'])->count());
    }
}
