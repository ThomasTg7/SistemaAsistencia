<?php

namespace Tests\Feature;

use App\Asistencia\EstadoJornada;
use App\Models\CambioTurno;
use App\Models\Correccion;
use App\Models\Empresa;
use App\Models\Jornada;
use App\Models\Marca;
use App\Models\Trabajador;
use App\Models\Turno;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use CreaAsistencia, RefreshDatabase;

    private string $publico;

    protected function setUp(): void
    {
        parent::setUp();
        $this->publico = sys_get_temp_dir().'/asistencia-'.uniqid();
        File::makeDirectory($this->publico);
        $this->app->usePublicPath($this->publico);
        CarbonImmutable::setTestNow($this->hora('2026-12-23 19:00'));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->publico);
        parent::tearDown();
    }

    private function sembrar(): void
    {
        $this->app->make(DemoSeeder::class)->setContainer($this->app)->__invoke();
    }

    public function test_crea_un_packing_completo_de_ejemplo(): void
    {
        $this->sembrar();

        $this->assertSame([2, 4, 40], [Empresa::count(), Turno::count(), Trabajador::count()]);
        foreach (Trabajador::all() as $t) {
            $this->assertMatchesRegularExpression('/^\d{2}\.\d{3}\.\d{3}-[\dK]$/', $t->rut);
            $this->assertTrue($this->rutValido(str_replace('.', '', $t->rut)), $t->rut);
            $this->assertNull($t->qr_code);
            $this->assertFileDoesNotExist($this->publico.'/qrcodes/'.$t->rut.'.png');
        }

        $ahora = CarbonImmutable::now();
        $jornadas = Jornada::all();
        $this->assertEqualsCanonicalizing(
            array_diff(array_column(EstadoJornada::cases(), 'value'), [EstadoJornada::Anulada->value]),
            $jornadas->map(fn (Jornada $j) => $j->estado($ahora)->value)->unique()->all()
        );
        $this->assertEqualsCanonicalizing([0, 1], $jornadas->pluck('horas_extra')->unique()->all());
        $this->assertTrue($jornadas->contains('salida_automatica', true));
        $this->assertGreaterThan(0, Correccion::count());
        $this->assertGreaterThan(0, CambioTurno::count());
        $this->assertSame(0, Marca::where('marcada_at', '>', $ahora->utc()->toDateTimeString())->where('origen', '!=', 'automatica')->count());
    }

    public function test_siempre_genera_los_mismos_datos(): void
    {
        $this->sembrar();
        $primera = $this->foto();
        foreach (['periodos_actividad', 'cambios_turno', 'jornadas', 'trabajadores', 'turnos', 'empresas', 'usuarios'] as $tabla) {
            DB::table($tabla)->delete();
        }
        $this->sembrar();

        $this->assertSame($primera, $this->foto());
    }

    private function foto(): array
    {
        return DB::table('jornadas')->join('trabajadores', 'trabajadores.id', '=', 'trabajador_id')
            ->orderBy('rut')->orderBy('fecha')
            ->get(['rut', 'nombres', 'fecha', 'ingreso_at', 'salida_at', 'extra_at', 'horas_extra'])->map(fn ($f) => (array) $f)->all();
    }

    public function test_se_niega_fuera_del_entorno_local(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        try {
            $this->sembrar();
            $this->fail('Debió rechazar producción.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('solo', $e->getMessage());
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }
        $this->assertSame(0, Empresa::count() + DB::table('usuarios')->count());
    }

    private function rutValido(string $rut): bool
    {
        [$numero, $digito] = explode('-', $rut);
        $suma = 0;
        foreach (array_reverse(str_split($numero)) as $i => $n) {
            $suma += (int) $n * ($i % 6 + 2);
        }

        return $digito === (['10' => 'K', '11' => '0'][11 - $suma % 11] ?? (string) (11 - $suma % 11));
    }
}
