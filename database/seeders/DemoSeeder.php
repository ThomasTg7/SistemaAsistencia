<?php

namespace Database\Seeders;

use App\Asistencia\CorregirJornada;
use App\Asistencia\OrigenMarca;
use App\Asistencia\RegistrarMarca;
use App\Asistencia\TipoMarca;
use App\Asistencia\VentanaTurno;
use App\Models\Empresa;
use App\Models\Jornada;
use App\Models\Trabajador;
use App\Models\Turno;
use App\Models\Usuario;
use App\Support\CodigoQr;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * Datos ficticios para probar en este computador. Solo corre en local o en tests.
 * Usuarios: "admin" y "coordinador", ambos con la contraseña CLAVE.
 */
class DemoSeeder extends Seeder
{
    public const CLAVE = 'demo-asistencia';

    private const DIAS = 10;

    private const NOMBRES = ['Camila', 'Matías', 'Valentina', 'Joaquín', 'Rosa', 'Héctor', 'Daniela', 'Sebastián', 'Elena', 'Rodrigo'];

    private const APELLIDOS = ['Aravena', 'Bustos', 'Cárdenas', 'Donoso', 'Espinoza', 'Fuentes', 'Gallardo', 'Henríquez', 'Ibarra', 'Jara', 'Leiva', 'Muñoz'];

    private Randomizer $azar;

    public function __construct(private readonly RegistrarMarca $registrar, private readonly CorregirJornada $corregir) {}

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Los datos de prueba solo se crean en el entorno local.');
        }

        $this->azar = new Randomizer(new Mt19937(2026)); // Semilla fija: siempre los mismos datos.

        DB::transaction(function () {
            Usuario::create(['usuario' => 'admin', 'nombre' => 'Administración Demo', 'tipo_usuario' => 'admin', 'password' => self::CLAVE]);
            Usuario::create(['usuario' => 'coordinador', 'nombre' => 'Coordinación Demo', 'tipo_usuario' => 'coordinador', 'password' => self::CLAVE]);

            $olivos = $this->crearEmpresa('Packing Los Olivos', ['17:00', '01:00', '03:00']);
            $rosa = $this->crearEmpresa('Packing Santa Rosa', ['15:00', '23:30', '01:30']);
            $trabajadores = $this->crearTrabajadores([...$olivos, ...$rosa]);

            $ahora = CarbonImmutable::now(VentanaTurno::ZONA);
            // Un cambio puntual ya cumplido y otro para mañana.
            $trabajadores[0]->cambiosTurno()->create(['fecha' => $ahora->subDays(3)->toDateString(), 'turno_id' => $olivos[1]->id]);
            $trabajadores[1]->cambiosTurno()->create(['fecha' => $ahora->addDay()->toDateString(), 'turno_id' => $olivos[1]->id]);

            foreach (range(self::DIAS, 0) as $dias) {
                foreach ($trabajadores as $trabajador) {
                    $this->simularDia($trabajador, $ahora->subDays($dias)->toDateString(), $ahora);
                }
            }
            $this->corregirUna($ahora);
        });
    }

    /** @return array{Turno, Turno} */
    private function crearEmpresa(string $nombre, array $noche): array
    {
        $turnos = Empresa::create(['nombre' => $nombre])->turnos();

        return [
            $turnos->create(['nombre' => 'Día', 'hora_entrada' => '07:00', 'hora_salida' => '16:00', 'extras_hasta' => '18:00']),
            $turnos->create(['nombre' => 'Noche', 'hora_entrada' => $noche[0], 'hora_salida' => $noche[1], 'extras_hasta' => $noche[2]]),
        ];
    }

    /**
     * @param  list<Turno>  $turnos
     * @return list<Trabajador>
     */
    private function crearTrabajadores(array $turnos): array
    {
        $trabajadores = [];
        foreach (range(0, 39) as $i) {
            $turno = $turnos[$i % 4];
            // Números sobre 40 millones: el Registro Civil aún no los asigna a personas.
            $rut = $this->rut(40_000_000 + $i * 1_237);
            $trabajadores[] = Trabajador::create([
                'empresa_id' => $turno->empresa_id,
                'turno_id' => $turno->id,
                'nombres' => self::NOMBRES[$i % 10],
                'apellidos' => self::APELLIDOS[$i % 12].' '.self::APELLIDOS[($i * 5 + 3) % 12],
                'rut' => $rut,
                'fecha_ingreso' => CarbonImmutable::now(VentanaTurno::ZONA)->subDays(30)->toDateString(),
                'qr_code' => CodigoQr::guardar($rut),
            ]);
        }

        return $trabajadores;
    }

    private function simularDia(Trabajador $trabajador, string $fecha, CarbonImmutable $ahora): void
    {
        // El sorteo ocurre siempre, aunque la hora sea futura, para no alterar los días siguientes.
        [$caso, $atrasoIngreso, $minutosSalida, $horas, $minutosExtra] = [
            $this->azar->getInt(1, 100), $this->azar->getInt(-20, 10), $this->azar->getInt(-3, 12),
            $this->azar->getInt(1, 2), $this->azar->getInt(-8, 5),
        ];
        $turno = $trabajador->cambiosTurno()->where('fecha', $fecha)->first()?->turno ?? $trabajador->turnoHabitual;
        $horario = $turno->horarioPara($fecha);
        $ingreso = [TipoMarca::Ingreso, $horario->inicio->addMinutes($atrasoIngreso)];
        $salida = [TipoMarca::Salida, $horario->fin->addMinutes($minutosSalida)];
        $extra = [TipoMarca::Extra, $horario->fin->addMinutes($horas * 60 + $minutosExtra)];

        $marcas = match (true) {
            $caso <= 7 => [],                                                      // Faltó.
            $caso <= 12 => [$ingreso],                                             // Olvidó la salida.
            $caso <= 15 => [$ingreso, [TipoMarca::Extra, $horario->fin->subMinutes(15)]], // Extra antes de tiempo.
            $caso <= 25 => [$ingreso, $extra],                                     // Extra sin salida.
            $caso <= 50 => [$ingreso, $salida, $extra],
            default => [$ingreso, $salida],
        };

        foreach ($marcas as [$tipo, $hora]) {
            if ($hora <= $ahora) {
                $origen = $this->azar->getInt(1, 10) === 1 ? OrigenMarca::Rut : OrigenMarca::Qr;
                $this->registrar->registrar($trabajador->rut, $tipo, $hora, $origen, 'coordinador');
            }
        }
    }

    private function corregirUna(CarbonImmutable $ahora): void
    {
        $jornada = Jornada::whereNull('salida_at')->where('por_revisar', false)
            ->where('cierra_at', '<', $ahora->subDays(2)->utc()->toDateTimeString())->orderBy('id')->first();
        if ($jornada) {
            $this->corregir->corregir($jornada, $jornada->ingreso_at, $jornada->fin_programado, null, 'Olvidó marcar la salida', 'admin');
        }
    }

    private function rut(int $numero): string
    {
        $suma = 0;
        foreach (array_reverse(str_split((string) $numero)) as $i => $digito) {
            $suma += (int) $digito * ($i % 6 + 2);
        }
        $verificador = 11 - $suma % 11;

        return $numero.'-'.match ($verificador) {
            10 => 'K',
            11 => '0',
            default => $verificador,
        };
    }
}
