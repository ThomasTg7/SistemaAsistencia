<?php

namespace Tests\Feature;

use App\Models\Trabajador;
use App\Models\Turno;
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
        $luis = Trabajador::where('rut', '12345678-5')->sole();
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
        $this->assertSame(['12345678-5', '56912345678', '000123', 'FONASA', '2026-12-01'],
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
            3 => 'El RUT 12345678-9 no es válido. Revisa el dígito verificador.',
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
        $r = $this->get('/trabajadores/plantilla')->assertOk();
        file_put_contents($ruta = $this->temporal(), $r->streamedContent());

        $libro = IOFactory::load($ruta);
        $hoja = $libro->getSheetByName('Personas');
        $this->assertStringContainsString('Listas!', $hoja->getCell('A2')->getDataValidation()->getFormula1());
        $this->assertSame('Prize', $libro->getSheetByName('Listas')->getCell('D1')->getValue());
        foreach (['Prize', 'Día', 'Luis', 'Rojas', '12345678-5', 46357] as $i => $valor) {
            $hoja->setCellValue([$i + 1, 2], $valor);
        }
        (new Xlsx($libro))->save($ruta);

        $this->subir(new UploadedFile($ruta, 'plantilla.xlsx', test: true), confirmar: true)->assertCreated();
        $this->assertSame('12345678-5', Trabajador::sole()->rut);
    }

    public function test_coordinador_no_importa(): void
    {
        $this->actingAs($this->crearUsuario('coordinador'));

        $this->subir($this->archivo([self::ENCABEZADOS]))->assertForbidden();
        $this->get('/trabajadores/plantilla')->assertRedirect('/inicio');
        $this->get('/trabajadores')->assertOk()->assertDontSee('Cargar Excel');
    }
}
