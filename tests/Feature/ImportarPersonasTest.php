<?php

namespace Tests\Feature;

use App\Asistencia\FaltantesTurno;
use App\Asistencia\ReporteAsistencia;
use App\Asistencia\TipoMarca;
use App\Models\Trabajador;
use App\Models\Turno;
use App\Support\Rut;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;

class ImportarPersonasTest extends TestCase
{
    use CreaAsistencia, RefreshDatabase;

    private const ENCABEZADOS = ['Empresa', 'Turno', 'Nombres', 'Apellidos', 'RUT', 'Fecha de ingreso'];

    private Turno $dia;

    /** @var list<string> */
    private array $temporales = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->dia = $this->crearTurnoDia($this->crearEmpresa());
        $this->actingAs($this->crearUsuario());
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), $this->temporales);
        parent::tearDown();
    }

    private function temporal(): string
    {
        return $this->temporales[] = tempnam(sys_get_temp_dir(), 'per');
    }

    /** @param list<list<mixed>> $filas */
    private function archivo(array $filas): UploadedFile
    {
        $libro = new Spreadsheet;
        foreach ($filas as $f => $fila) {
            foreach ($fila as $c => $valor) {
                $libro->getActiveSheet()->getCell([$c + 1, $f + 1])
                    ->setValueExplicit($valor, is_string($valor) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
            }
        }
        (new Xlsx($libro))->save($ruta = $this->temporal());

        return new UploadedFile($ruta, 'personas.xlsx', test: true);
    }

    private function subir(UploadedFile $archivo, bool $confirmar = false)
    {
        return $this->post('/trabajadores/importar', ['archivo' => $archivo, 'confirmar' => $confirmar ? 1 : 0], ['Accept' => 'application/json']);
    }

    public function test_temporada_con_ochenta_personas_y_cincuenta_bajas_conserva_el_excel(): void
    {
        $this->travelTo($this->hora('2026-12-22 07:00'));
        $this->crearTurnoNoche($this->dia->empresa);
        $filas = [self::ENCABEZADOS];
        foreach (range(10000000, 10000079) as $numero) {
            $rut = collect(str_split('0123456789K'))->map(fn ($dv) => "$numero-$dv")
                ->first(fn ($rut) => Rut::valido($rut));
            $filas[] = ['Prize', 'Noche', 'Persona', 'Prueba', $rut, '2026-12-01'];
        }
        $filas[] = $filas[1];
        $this->subir($this->archivo($filas))->assertOk()->assertJsonCount(80, 'nuevas')->assertJsonCount(1, 'errores');
        array_pop($filas);
        $this->subir($this->archivo($filas), confirmar: true)->assertCreated();
        $this->subir($this->archivo($filas))->assertOk()->assertJsonCount(80, 'existentes');
        $ids = Trabajador::orderBy('id')->pluck('id')->all();
        $this->assertCount(80, $ids);

        $aplicar = function (string $accion, array $ids, array $opciones = []) {
            $confirmacion = $this->postJson(route('trabajadores.lotes.vista'),
                compact('accion', 'ids') + ['seleccion' => 'marcados'] + $opciones)
                ->assertOk()->assertJsonPath('cantidad', count($ids))->assertJsonPath('conflictos', [])->json('confirmacion');

            return $this->postJson(route('trabajadores.lotes.confirmar'), compact('confirmacion'))->assertOk();
        };
        $aplicar('turno_habitual', $ids, ['turno_id' => $this->dia->id]);
        $this->assertSame(80, Trabajador::where('turno_id', $this->dia->id)->count());
        $hoja = $aplicar('imprimir', $ids);
        $this->assertSame(80, substr_count($hoja->getContent(), '<article>'));
        $this->get(route('trabajadores.qr', $ids[0]))->assertOk()->assertHeader('Content-Type', 'image/png');
        $marca = ['rut' => $filas[1][4], 'origen' => 'qr'];
        $this->postJson(route('asistencia.registrar'), $marca + ['tipo' => 'ingreso'])->assertCreated();
        $this->travelTo($this->hora('2026-12-22 16:00'));
        $this->postJson(route('asistencia.registrar'), $marca + ['tipo' => 'salida'])->assertCreated();
        $reporte = fn () => app(ReporteAsistencia::class)->excel()->getSheetByName('Registro Bruto')->toArray();
        $antes = $reporte();
        $this->assertCount(2, $antes);
        $aplicar('baja', array_slice($ids, 0, 50));
        $this->assertSame(30, Trabajador::activos()->count());
        $this->assertSame($antes, $reporte());
        $faltantes = FaltantesTurno::consultar($this->dia, '2026-12-22', TipoMarca::Ingreso);
        $this->assertEqualsCanonicalizing(array_slice($ids, 50), $faltantes['trabajadores']->modelKeys());
    }

    public function test_ignora_tildes_y_mayusculas_sin_cambiar_la_identidad(): void
    {
        $this->dia->empresa->update(['nombre' => 'Los Álamos']);
        $filas = [
            ['EMPRÉSA', 'tUrNo', 'NOMBRES', 'apellidos', 'rut', 'FECHA DE INGRESO', 'TELEFONO', 'prevision de SALUD'],
            ['LOS ALAMOS', 'dia', 'José María', 'Muñoz Díaz', '123456785', '01/12/2026', '00123', 'fÓnAsa'],
            ['los álamos', 'DÍA', 'Ana', 'Pérez', '12345670k', '02/12/2026', '', 'isapré'],
        ];
        $this->subir($this->archivo($filas), confirmar: true)->assertCreated();
        $this->assertDatabaseHas('trabajadores', [
            'nombres' => 'José María', 'apellidos' => 'Muñoz Díaz', 'numero_contacto' => '00123',
            'turno_id' => $this->dia->id, 'empresa_id' => $this->dia->empresa_id, 'sistema_salud' => 'FONASA',
        ]);
        $this->assertDatabaseHas('trabajadores', ['rut' => '12.345.670-K', 'sistema_salud' => 'ISAPRE']);
    }

    public function test_no_elige_una_empresa_ambigua_sin_confirmar_el_nombre(): void
    {
        // Se diferencia por un signo: MariaDB ya impide dos empresas que solo cambian en tildes.
        $this->crearTurnoDia($this->crearEmpresa('Pri-ze'));
        $this->subir($this->archivo([
            self::ENCABEZADOS,
            ['PRIZE', 'dia', 'Ana', 'Pérez', '123456785', '01/12/2026'],
            ['Prize', 'dia', 'Luis', 'Rojas', '11111111-1', '01/12/2026'],
        ]))->assertOk()->assertJsonPath('errores.0.fila', 2)->assertJsonPath('nuevas', ['Luis Rojas']);
    }

    public function test_excel_admite_rut_numerico_y_k_minuscula(): void
    {
        $filas = [
            self::ENCABEZADOS,
            ['Prize', 'Día', 'Luis', 'Rojas', 123456785, '01/12/2026'],
            ['Prize', 'Día', 'Ana', 'Soto', '12345670k', '01/12/2026'],
        ];
        $this->subir($this->archivo($filas), confirmar: true)->assertCreated();
        $this->assertEqualsCanonicalizing(['12.345.678-5', '12.345.670-K'], Trabajador::pluck('rut')->all());
    }

    public function test_primero_revisa_y_solo_guarda_al_confirmar(): void
    {
        $this->crearTrabajador($this->dia, '22222222-2');
        $filas = [
            self::ENCABEZADOS,
            ['prize', 'dia', 'Luis', 'Rojas', '12.345.678-5', '01/12/2026'],
            ['Prize', 'Día', 'Ana', 'Soto', '22222222-2', '2026-12-01'],
            ['Prize', 'Tarde', 'Eva', 'Mora', '11111111-1', 46357],
            ['', '', '', '', '', ''],
        ];

        $this->subir($this->archivo($filas))->assertOk()
            ->assertJsonPath('nuevas', ['Luis Rojas'])
            ->assertJsonPath('existentes', ['Ana Soto'])
            ->assertJsonPath('errores', [['fila' => 4, 'nombre' => 'Eva Mora', 'mensaje' => 'El turno "Tarde" no existe en Prize.']]);
        $this->assertSame(1, Trabajador::count());

        $this->subir($this->archivo($filas), confirmar: true)->assertCreated()->assertJsonPath('message', 'Se agregó 1 persona.');
        $luis = Trabajador::where('rut', '12.345.678-5')->sole();
        $this->assertSame([$this->dia->id, $this->dia->empresa_id, '2026-12-01'], [$luis->turno_id, $luis->empresa_id, substr($luis->fecha_ingreso, 0, 10)]);
        $this->assertSame(2, Trabajador::count());
    }

    public function test_acepta_columnas_propias_en_otro_orden(): void
    {
        $this->subir($this->archivo([
            ['Nómina diciembre'],
            ['RUT*', 'apellido', 'NOMBRE', 'Celular', 'Ingreso', 'turno', 'empresa', 'N° cuenta', 'Salud', 'Talla'],
            [123456785, 'Rojas', 'Luis', 56912345678, 46357, 'Día', 'Prize', '000123', 'Fonasa', 'M'],
        ]), confirmar: true)->assertCreated();

        $luis = Trabajador::sole();
        $this->assertSame(['12.345.678-5', '56912345678', '000123', 'FONASA', '2026-12-01'],
            [$luis->rut, $luis->numero_contacto, $luis->numero_cuenta, $luis->sistema_salud, substr($luis->fecha_ingreso, 0, 10)]);
    }

    public function test_explica_cada_error(): void
    {
        $r = $this->subir($this->archivo([
            self::ENCABEZADOS,
            ['Otra', 'Día', 'A', 'B', '11111111-1', '01/12/2026'],
            ['Prize', 'Día', 'A', 'B', '12345678-9', '01/12/2026'],
            ['Prize', 'Día', 'A', '', '11111111-1', '01/12/2026'],
            ['Prize', 'Día', 'A', 'B', '11111111-1', '31/02/2026'],
            ['Prize', 'Día', 'A', 'B', '12345678-5', '01/12/2026'],
            ['Prize', 'Día', 'C', 'D', '12345678-5', '01/12/2026'],
        ]))->assertOk();

        $this->assertSame([
            2 => 'La empresa "Otra" no existe o está desactivada.',
            3 => 'El RUT 12.345.678-9 no es válido. Revisa el dígito verificador.',
            4 => 'El campo apellidos es obligatorio.',
            5 => 'La fecha de ingreso no es válida. Escríbela como 31/12/2026.',
            7 => 'El RUT está repetido en la fila 6.',
        ], array_column($r->json('errores'), 'mensaje', 'fila'));
    }

    public function test_rechaza_archivos_que_no_sirven(): void
    {
        $this->subir($this->archivo([['Nombre', 'Edad'], ['Ana', 30]]))->assertUnprocessable()
            ->assertJsonPath('errors.archivo.0', 'No encontré la columna RUT. Usa la plantilla o revisa los títulos de tu Excel.');
        $this->subir($this->archivo([['RUT', 'Nombres'], ['11111111-1', 'Ana']]))->assertUnprocessable()
            ->assertJsonPath('errors.archivo.0', 'Faltan columnas: Empresa, Turno, Apellidos, Fecha de ingreso.');
        $this->subir($this->archivo([self::ENCABEZADOS]))->assertUnprocessable()
            ->assertJsonPath('errors.archivo.0', 'El Excel no tiene personas.');

        file_put_contents($ruta = $this->temporal(), 'esto no es un Excel');
        $this->subir(new UploadedFile($ruta, 'x.xlsx', test: true))->assertUnprocessable()
            ->assertJsonPath('errors.archivo.0', 'No se pudo leer el archivo. Guárdalo como Excel (.xlsx) y súbelo de nuevo.');
        $this->subir(UploadedFile::fake()->create('x.pdf', 5))->assertUnprocessable();
        $this->assertSame(0, Trabajador::count());
    }

    public function test_la_plantilla_llena_se_puede_subir(): void
    {
        $this->get('/trabajadores')->assertOk()->assertSee('Cómo llenar el Excel')
            ->assertSee('Obligatorios · verde oscuro')->assertSee('Opcionales · verde claro')
            ->assertSee('La empresa y el turno deben estar activos');
        $r = $this->get('/trabajadores/plantilla')->assertOk();
        file_put_contents($ruta = $this->temporal(), $r->streamedContent());

        $libro = IOFactory::load($ruta);
        $hoja = $libro->getSheetByName('Personas');
        $this->assertSame(array_map(fn ($titulo) => $titulo.' *', self::ENCABEZADOS), $hoja->rangeToArray('A1:F1')[0]);
        $this->assertSame('Teléfono', $hoja->getCell('G1')->getValue());
        $this->assertStringContainsString('123456785', $libro->getSheetByName('Instrucciones')->getCell('A4')->getValue());
        $this->assertStringContainsString('Listas!', $hoja->getCell('A2')->getDataValidation()->getFormula1());
        $this->assertSame('Prize', $libro->getSheetByName('Listas')->getCell('D1')->getValue());
        $this->assertFalse($hoja->getCell('B2')->getDataValidation()->getShowErrorMessage());
        $hoja->setCellValue('A2', 'prÍzE');
        $this->assertSame('PRIZE', $libro->getSheetByName('Listas')->getCell('E2')->getCalculatedValue());
        foreach (['Prize', 'Día', 'Luis', 'Rojas', '12345678-5', 46357] as $i => $valor) {
            $hoja->setCellValue([$i + 1, 2], $valor);
        }
        (new Xlsx($libro))->save($ruta);

        $this->subir(new UploadedFile($ruta, 'plantilla.xlsx', test: true), confirmar: true)->assertCreated();
        $this->assertSame('12.345.678-5', Trabajador::sole()->rut);
    }

    public function test_coordinador_no_importa(): void
    {
        $this->actingAs($this->crearUsuario('coordinador'));

        $this->subir($this->archivo([self::ENCABEZADOS]))->assertForbidden();
        $this->get('/trabajadores/plantilla')->assertForbidden();
        $this->get('/trabajadores')->assertOk()->assertDontSee('Cargar Excel');
    }

    public function test_reactivar_por_archivo_es_independiente_de_las_altas_y_no_sobrescribe(): void
    {
        $persona = $this->crearTrabajador($this->dia);
        $persona->periodosActividad()->update(['fecha_retiro' => '2026-12-10']);
        $persona->forceFill(['activo' => false])->save();
        $archivo = $this->archivo([self::ENCABEZADOS,
            ['Prize', 'Día', 'Otro', 'Nombre', $persona->rut, '11/12/2026'],
            ['Prize', 'Día', 'Persona', 'Nueva', '11111111-1', '11/12/2026'],
        ]);
        $this->subir($archivo)->assertOk()->assertJsonCount(1, 'inactivas')->assertJsonCount(1, 'nuevas');
        $this->subir($archivo, true)->assertCreated();
        $this->assertFalse($persona->fresh()->activo);
        $this->postJson('/trabajadores/importar', ['archivo' => $archivo, 'confirmar' => 1, 'reactivar' => 1])->assertOk();
        $this->assertTrue($persona->fresh()->activo);
        $this->assertSame('Ana María', $persona->fresh()->nombres);
        $this->assertSame(2, $persona->periodosActividad()->count());
    }

    public function test_avisa_si_la_fecha_de_ingreso_queda_fuera_de_limites(): void
    {
        $this->travelTo('2026-12-29 10:00');
        $this->subir($this->archivo([self::ENCABEZADOS, ['Prize', 'Día', 'Ana', 'Soto', '12.345.678-5', '01/12/2062']]))
            ->assertOk()->assertJsonCount(0, 'nuevas')
            ->assertJsonPath('errores.0.mensaje', 'La fecha de ingreso debe estar entre 01/01/1950 y 29/12/2027.');
    }

    public function test_editor_muestra_todos_los_errores_y_permite_corregir_sin_resubir(): void
    {
        $url = '/trabajadores/importar';
        $archivo = $this->archivo([
            [...self::ENCABEZADOS, 'Mi teléfono'],
            ['Otra', '', '1234', '', 'mal', '31/02/2026', '001234'],
        ]);
        $r = $this->postJson($url, ['archivo' => $archivo, 'editable' => true])->assertOk()
            ->assertJsonPath('editor.omitidas.G', 'Mi teléfono')
            ->assertJsonPath('editor.extras.2.G', '001234')
            ->assertJsonCount(5, 'revision.2.errores')
            ->assertJsonStructure(['revision' => [2 => ['avisos' => ['nombres']]]]);
        $filas = $r->json('editor.filas');
        $filas[2] = ['empresa' => 'Prize', 'turno' => 'Día', 'nombres' => 'Luis', 'apellidos' => 'Soto',
            'rut' => '123456785', 'fecha_ingreso' => '2026-02-28', 'numero_contacto' => $r->json('editor.extras.2.G')];
        $this->postJson($url, compact('filas'))->assertOk()->assertJsonPath('revision.2.estado', 'nueva');
        $this->assertSame(0, Trabajador::count());
        $datos = ['filas' => $filas, 'confirmar' => true, 'seleccion' => [2]];
        $this->postJson($url, $datos)->assertCreated();
        $this->postJson($url, $datos)->assertConflict();
        $this->assertSame('001234', Trabajador::sole()->numero_contacto);
        $filas[2]['nombres'] = 'Ana';
        $this->postJson($url, compact('filas'))->assertJsonPath('revision.2.estado', 'existente')
            ->assertJsonStructure(['revision' => [2 => ['avisos' => ['rut']]]]);
        $this->assertSame('Luis', Trabajador::sole()->nombres);
    }

    public function test_editor_revalida_campos_seleccion_y_permisos(): void
    {
        $url = '/trabajadores/importar';
        $this->postJson($url, ['filas' => [2 => ['empresa_id' => '1']]])->assertUnprocessable();
        $this->postJson($url, ['filas' => [2 => ['rut' => ['123']]]])->assertUnprocessable();
        $this->postJson($url, ['filas' => [2 => ['rut' => 'mal']], 'confirmar' => true, 'seleccion' => [2]])->assertConflict();
        $this->assertSame(0, Trabajador::count());
        $this->actingAs($this->crearUsuario('coordinador'));
        $this->postJson($url, ['filas' => [2 => ['nombres' => 'Luis']], 'descargar' => true])->assertForbidden();
    }

    public function test_copia_marca_errores_y_conserva_texto_literal(): void
    {
        $r = $this->postJson('/trabajadores/importar', [
            'filas' => [7 => ['rut' => 'mal', 'nombres' => '=1+2', 'numero_cuenta' => '000123']], 'descargar' => true,
        ])->assertOk()->assertDownload('Personas_corregidas.xlsx');
        file_put_contents($ruta = $this->temporal(), $r->streamedContent());
        $hoja = IOFactory::load($ruta)->getSheetByName('Personas');
        $this->assertSame('000123', $hoja->getCell('K2')->getValue());
        $this->assertSame('=1+2', $hoja->getCell('C2')->getValue());
        $this->assertFalse($hoja->getCell('C2')->isFormula());
        $this->assertStringContainsString('RUT', $hoja->getComment('E2')->getText()->getPlainText());
        $this->assertSame(0, Trabajador::count());
    }

    public function test_editor_separa_reingresos_y_detecta_una_fecha_anterior_al_retiro(): void
    {
        $persona = $this->crearTrabajador($this->dia);
        $persona->periodosActividad()->update(['fecha_retiro' => '2026-12-10']);
        $persona->forceFill(['activo' => false])->save();
        $filas = [2 => ['empresa' => 'Prize', 'turno' => 'Día', 'nombres' => 'Otro', 'apellidos' => 'Nombre',
            'rut' => $persona->rut, 'fecha_ingreso' => '2026-12-09']];
        $url = '/trabajadores/importar';
        $this->postJson($url, compact('filas'))->assertJsonPath('revision.2.estado', 'error')
            ->assertJsonStructure(['revision' => [2 => ['errores' => ['fecha_ingreso']]]]);
        $filas[2]['fecha_ingreso'] = '2026-12-11';
        $this->postJson($url, compact('filas'))->assertJsonPath('revision.2.estado', 'reingreso');
        $this->postJson($url, ['filas' => $filas, 'confirmar' => true, 'reactivar' => true, 'seleccion' => [2]])->assertOk();
        $this->assertTrue($persona->fresh()->activo);
        $this->assertSame('Ana María', $persona->fresh()->nombres);
    }
}
