<?php

namespace Tests\Feature;

use App\Asistencia\CorregirJornada;
use App\Asistencia\OrigenMarca;
use App\Asistencia\RegistrarMarca;
use App\Asistencia\ReporteAsistencia;
use App\Asistencia\TipoMarca;
use App\Models\Respaldo;
use App\Models\Usuario;
use App\Respaldos\ArchivoRespaldo;
use App\Respaldos\EnsayoRespaldo;
use App\Respaldos\FalloRespaldo;
use App\Respaldos\GestionRespaldos;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;
use ZipArchive;

class RespaldosTest extends TestCase
{
    use CreaAsistencia;

    private const CONEXION = 'prueba_respaldos';

    private ?string $conexionOriginal = null;

    private ?string $baseCreada = null;

    private string $temporal;

    private GestionRespaldos $respaldos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararBaseAislada();

        $this->temporal = sys_get_temp_dir().'/sistema-respaldos-'.Str::uuid();
        mkdir($this->temporal, 0700);
        mkdir($this->temporal.'/identidad', 0700);
        mkdir($this->temporal.'/replica', 0700);
        config([
            'respaldos.clave' => null,
            'respaldos.directorio' => $this->temporal.'/copias',
            'respaldos.identidad' => $this->temporal.'/identidad',
            'respaldos.bloqueo' => $this->temporal.'/respaldos.lock',
            'respaldos.disco_replica' => 'replica_prueba',
            'filesystems.disks.replica_prueba' => [
                'driver' => 'local', 'root' => $this->temporal.'/replica', 'throw' => true,
            ],
        ]);
        $this->respaldos = app(GestionRespaldos::class);
        $this->travelTo($this->hora('2026-12-26 09:00'));
    }

    protected function tearDown(): void
    {
        try {
            if ($this->conexionOriginal !== null) {
                DB::purge(self::CONEXION);
                DB::setDefaultConnection($this->conexionOriginal);
                if ($this->baseCreada !== null) {
                    DB::connection()->statement("DROP DATABASE `{$this->baseCreada}`");
                }
            }
        } finally {
            if (isset($this->temporal)) {
                (new Filesystem)->deleteDirectory($this->temporal);
            }
            parent::tearDown();
        }
    }

    public function test_copia_zip_y_replica_permiten_restaurar_una_jornada_sin_revertir_datos_actuales(): void
    {
        $admin = $this->crearUsuario();
        $admin->forceFill(['remember_token' => 'token-recordarme-prueba'])->save();
        $empresa = $this->crearEmpresa('Nombre original');
        $noche = $this->crearTurnoNoche($empresa);
        $persona = $this->crearTrabajador($noche);
        $marcar = app(RegistrarMarca::class);
        $entrada = $this->hora('2026-12-25 17:07');
        $marcar->registrar($persona->rut, TipoMarca::Ingreso, $entrada, OrigenMarca::Qr);
        $jornada = $marcar->registrar($persona->rut, TipoMarca::Salida, $this->hora('2026-12-26 00:55'), OrigenMarca::Qr)->jornada;
        app(CorregirJornada::class)->corregir($jornada, $entrada, $this->hora('2026-12-26 00:57'), null, 'Verificado en prueba', $admin->usuario);
        DB::table('ajustes')->insert(['id' => 1, 'logo' => 'ensayo.png']);
        file_put_contents($this->temporal.'/identidad/ensayo.png', 'logo-ficticio');
        file_put_contents($this->temporal.'/identidad/anterior.png', 'archivo-descartado');
        DB::table('password_reset_tokens')->insert(['email' => 'ficticio@example.test', 'token' => 'solo-prueba']);
        $excel = $this->filasExcel();

        $respaldo = $this->respaldos->crear();
        $this->assertSame(Respaldo::VERIFICADO, $respaldo->estado, $respaldo->motivo ?? '');
        $archivo = $this->respaldos->rutaLocal($respaldo);
        $replica = $this->temporal.'/replica/'.$respaldo->archivo;
        $this->assertFileEquals($archivo, $replica);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($archivo));
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $this->assertSame(ZipArchive::EM_NONE, $zip->statIndex($i)['encryption_method']);
            $this->assertNotFalse($zip->getFromIndex($i));
        }
        $zip->close();

        $empresa->update(['nombre' => 'Nombre cambiado tras copia']);
        file_put_contents($this->temporal.'/identidad/ensayo.png', 'logo-cambiado');
        $conexionOrigen = DB::connection();
        $resultado = app(EnsayoRespaldo::class)->ejecutar($replica, comprobar: function ($base, $directorio) use ($excel, $admin) {
            $this->assertFileExists($base);
            $this->assertSame('logo-ficticio', file_get_contents("$directorio/identidad/ensayo.png"));
            $this->assertFileDoesNotExist("$directorio/identidad/anterior.png");
            $this->assertSame('ensayo.png', DB::table('ajustes')->value('logo'));
            $cuenta = Usuario::findOrFail($admin->usuario);
            $this->assertTrue(Hash::check('clave-de-prueba', $cuenta->password));
            $this->assertTrue(Gate::forUser($cuenta)->allows('administrar'));
            $this->assertNull($cuenta->remember_token);
            $this->assertSame(0, DB::table('password_reset_tokens')->count());
            $this->assertSame(1, DB::table('jornadas')->count());
            $this->assertSame(2, DB::table('marcas')->count());
            $this->assertSame('Verificado en prueba', DB::table('correcciones')->value('motivo'));
            $this->assertSame($excel, $this->filasExcel());
            $this->assertSame('array', config('mail.default'));
        });

        $this->assertSame(1, $resultado['tablas']['jornadas']);
        $this->assertNull($resultado['destino']);
        $this->assertSame($conexionOrigen, DB::connection());
        $this->assertSame('Nombre cambiado tras copia', $empresa->fresh()->nombre);
        $this->assertNotNull($respaldo->fresh()->ensayado_en);
        $this->assertDatabaseHas('actividad', ['accion' => 'respaldos.ensayado']);
    }

    public function test_falta_de_espacio_destino_inaccesible_y_tarea_omitida_conservan_copia_verificada(): void
    {
        $this->assertSame(7, $this->respaldos->retencion());
        $this->respaldos->cambiarRetencion(1);
        $previo = $this->respaldos->crear(programado: true);
        $this->assertSame(Respaldo::VERIFICADO, $previo->estado, $previo->motivo ?? '');
        $this->assertSame($previo->id, $this->respaldos->crear(programado: true)->id);
        $archivo = $this->respaldos->rutaLocal($previo);
        $this->assertSame([], $this->respaldos->estado(verificarArchivos: true)['alertas']);

        $this->travelTo($this->hora('2026-12-27 04:05'));
        $this->assertContains('Falta confirmar la última copia programada.', $this->respaldos->estado()['alertas']);
        $this->artisan('respaldos:estado')->assertFailed();

        config(['respaldos.espacio_minimo' => PHP_INT_MAX]);
        $espacio = $this->respaldos->crear();
        $this->assertSame(Respaldo::FALLIDO, $espacio->estado);
        $this->assertStringContainsString('espacio suficiente', $espacio->motivo);

        config(['respaldos.espacio_minimo' => 0, 'respaldos.disco_replica' => 'disco_inaccesible']);
        $destino = $this->respaldos->crear();
        $this->assertSame(Respaldo::FALLIDO, $destino->estado);
        $this->assertStringContainsString('destino de réplica', $destino->motivo);
        $this->assertSame($previo->sha256, hash_file('sha256', $archivo));
        $this->assertSame(Respaldo::VERIFICADO, $previo->fresh()->estado);
        $this->assertCount(1, glob($this->temporal.'/copias/*.zip'));

        config(['respaldos.disco_replica' => 'replica_prueba']);
        $this->artisan('respaldos:crear', ['--programado' => true])->assertSuccessful();
        $this->assertSame(Respaldo::RETIRADO, $previo->fresh()->estado);
        $this->assertFileDoesNotExist($archivo);
        $this->assertCount(1, glob($this->temporal.'/replica/*.zip'));
        $this->assertSame([], $this->respaldos->estado(verificarArchivos: true)['alertas']);
        $codigo = Artisan::call('respaldos:estado', ['--verificar-archivos' => true]);
        $this->assertSame(0, $codigo, Artisan::output());
    }

    public function test_la_replica_alterada_se_detecta(): void
    {
        $respaldo = $this->respaldos->crear(programado: true);
        $this->assertSame(Respaldo::VERIFICADO, $respaldo->estado, $respaldo->motivo ?? '');
        $replica = $this->temporal.'/replica/'.$respaldo->archivo;
        file_put_contents($replica, 'alterado', FILE_APPEND);
        $this->assertContains('La réplica externa no coincide con el respaldo local.',
            $this->respaldos->estado(verificarArchivos: true)['alertas']);
    }

    public function test_solo_administracion_descarga_reconfirmando_la_contrasena(): void
    {
        $admin = $this->crearUsuario();
        $coordinador = $this->crearUsuario('coordinador');
        $copia = $this->respaldos->crear();
        $this->assertSame(Respaldo::VERIFICADO, $copia->estado, $copia->motivo ?? '');
        $ruta = route('respaldos.descargar', $copia);
        $this->get(route('respaldos.index'))->assertRedirect(route('login'));
        $this->actingAs($coordinador)->get(route('respaldos.index'))->assertForbidden();
        $this->post($ruta, ['current_password' => 'clave-de-prueba'])->assertForbidden();

        $this->actingAs($admin)->get(route('respaldos.index'))->assertOk()->assertSee('Última copia verificada');
        $this->from(route('respaldos.index'))->post($ruta, ['current_password' => 'incorrecta'])
            ->assertRedirect(route('respaldos.index'))->assertSessionHasErrors('current_password');
        $this->assertDatabaseMissing('actividad', ['accion' => 'respaldos.descargado']);
        $descarga = $this->post($ruta, ['current_password' => 'clave-de-prueba'])->assertDownload($copia->archivo);
        $this->assertStringContainsString('no-store', $descarga->headers->get('Cache-Control'));
        $this->assertSame($copia->sha256, hash('sha256', $descarga->streamedContent()));
        $this->assertDatabaseHas('actividad', ['accion' => 'respaldos.descargado', 'usuario' => $admin->usuario]);
    }

    public function test_descarga_anterior_se_abre_sin_clave_y_conserva_el_original(): void
    {
        $admin = $this->crearUsuario();
        $copia = $this->respaldos->crear();
        $ruta = $this->respaldos->rutaLocal($copia);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($ruta));
        $clave = str_repeat('ab', 32);
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $this->assertTrue($zip->setEncryptionIndex($i, ZipArchive::EM_AES_256, $clave));
        }
        $this->assertTrue($zip->close());
        clearstatcache();
        $copia->update(['sha256' => hash_file('sha256', $ruta), 'bytes' => filesize($ruta)]);
        config(['respaldos.clave' => $clave]);
        $descarga = $this->actingAs($admin)->post(route('respaldos.descargar', $copia),
            ['current_password' => 'clave-de-prueba'])->assertDownload();
        $archivo = $this->temporal.'/descarga.zip';
        file_put_contents($archivo, $descarga->streamedContent());
        $this->assertSame((int) $descarga->headers->get('Content-Length'), filesize($archivo));
        $this->assertSame($copia->sha256, hash_file('sha256', $ruta));
        $this->assertSame([], glob(dirname($ruta).'/.descarga-*'));
        $lector = app(ArchivoRespaldo::class);
        $esperado = $lector->verificar($ruta);
        config(['respaldos.clave' => null]);
        $this->assertSame($esperado, $lector->verificar($archivo));
        $this->expectException(FalloRespaldo::class);
        $lector->verificar($ruta);
    }

    private function prepararBaseAislada(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('array', config('mail.default'));
        $this->conexionOriginal = DB::getDefaultConnection();
        $conexion = DB::connection($this->conexionOriginal);
        $motor = $conexion->getDriverName();
        $this->assertContains($motor, ['sqlite', 'mysql', 'mariadb']);

        if ($motor === 'sqlite') {
            $configuracion = ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true];
        } else {
            // El respaldo necesita iniciar la primera transacción de MySQL sobre datos confirmados.
            $nombre = self::CONEXION.'_'.str_replace('-', '', (string) Str::uuid());
            $conexion->statement("CREATE DATABASE `$nombre` CHARACTER SET utf8mb4");
            $this->baseCreada = $nombre;
            $configuracion = $conexion->getConfig();
            unset($configuracion['name'], $configuracion['url'], $configuracion['read'], $configuracion['write']);
            $configuracion['database'] = $nombre;
        }

        config(['database.connections.'.self::CONEXION => $configuracion]);
        DB::setDefaultConnection(self::CONEXION);
        $this->assertSame(0, Artisan::call('migrate', ['--database' => self::CONEXION, '--force' => true]), Artisan::output());
    }

    private function filasExcel(): array
    {
        $libro = app(ReporteAsistencia::class)->excel();
        try {
            return collect($libro->getAllSheets())->map(fn ($hoja) => $hoja->toArray(formatData: true))->all();
        } finally {
            $libro->disconnectWorksheets();
        }
    }
}
