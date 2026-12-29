<?php

namespace Tests\Feature;

use App\Asistencia\MarcaRechazada;
use App\Asistencia\OrigenMarca;
use App\Asistencia\RegistrarMarca;
use App\Asistencia\ResultadoMarca;
use App\Asistencia\TipoMarca;
use App\Asistencia\TurnoVigente;
use App\Models\CambioTurno;
use App\Models\Jornada;
use App\Models\Marca;
use App\Models\Trabajador;
use App\Models\Turno;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreaAsistencia;
use Tests\TestCase;

/** Los números de los tests corresponden a los casos de aceptación del diseño. */
class RegistrarMarcaTest extends TestCase
{
    use CreaAsistencia, RefreshDatabase;

    private const RUT = '12345678-5';

    private Turno $noche;

    private Trabajador $ana;

    protected function setUp(): void
    {
        parent::setUp();
        $this->noche = $this->crearTurnoNoche($this->crearEmpresa());
        $this->ana = $this->crearTrabajador($this->noche, self::RUT);
    }

    private function marcar(TipoMarca $tipo, string $hora, string $rut = self::RUT, ?string $fecha = null, ?string $motivo = null): ResultadoMarca
    {
        return app(RegistrarMarca::class)->registrar($rut, $tipo, $this->hora($hora), OrigenMarca::Qr, 'admin', $fecha, $motivo);
    }

    private function rechaza(string $mensaje, TipoMarca $tipo, string $hora, string $rut = self::RUT, ?string $fecha = null, ?string $motivo = null): MarcaRechazada
    {
        $marcas = Marca::count();
        $jornadas = Jornada::count();
        try {
            $this->marcar($tipo, $hora, $rut, $fecha, $motivo);
        } catch (MarcaRechazada $e) {
            $this->assertSame($mensaje, $e->getMessage());
            $this->assertSame($marcas, Marca::count(), 'Un rechazo no debe guardar marcas.');
            $this->assertSame($jornadas, Jornada::count(), 'Un rechazo no debe crear jornadas.');

            return $e;
        }
        $this->fail("Se esperaba rechazo: $mensaje");
    }

    private function ingresar(string $hora = '2026-12-21 17:05'): void
    {
        $this->marcar(TipoMarca::Ingreso, $hora);
    }

    private function salir(string $hora = '2026-12-22 00:58'): void
    {
        $this->marcar(TipoMarca::Salida, $hora);
    }

    private function usarTurnoDia(): Turno
    {
        $dia = $this->crearTurnoDia($this->noche->empresa);
        $this->ana->update(['turno_id' => $dia->id]);

        return $dia;
    }

    // ---- Casos de aceptación -------------------------------------------------

    public function test_01_ingreso_antes_de_la_tolerancia(): void
    {
        $e = $this->rechaza('Fuera de horario. Ingreso permitido de 16:30 a 01:00.', TipoMarca::Ingreso, '2026-12-21 16:29');
        $this->assertTrue($e->fueraDeVentana);
    }

    public function test_02_ingreso_en_el_limite(): void
    {
        $r = $this->marcar(TipoMarca::Ingreso, '2026-12-21 16:30');

        $this->assertSame('Ingreso registrado a las 16:30.', $r->mensaje);
        $this->assertSame('2026-12-21', $r->jornada->fecha->toDateString());
    }

    public function test_03_ingreso_y_salida_al_final_del_turno(): void
    {
        $this->ingresar('2026-12-22 00:50');
        $r = $this->marcar(TipoMarca::Salida, '2026-12-22 00:55');

        $this->assertSame('2026-12-21', $r->jornada->fecha->toDateString());
        $this->assertSame('Salida registrada a las 00:55.', $r->mensaje);
        $this->assertSame(1, Jornada::count());
    }

    public function test_04_ingreso_y_salida_en_la_tolerancia_final(): void
    {
        $this->ingresar('2026-12-22 01:00');
        $r = $this->marcar(TipoMarca::Salida, '2026-12-22 01:20');

        $this->assertSame('2026-12-21', $r->jornada->fecha->toDateString());
    }

    public function test_04b_ingreso_con_el_turno_terminado(): void
    {
        $e = $this->rechaza('Fuera de horario. Ingreso permitido de 16:30 a 01:00.', TipoMarca::Ingreso, '2026-12-22 01:01');
        $this->assertTrue($e->fueraDeVentana, 'El administrador puede registrarlo con motivo.');
    }

    public function test_05_salida_en_el_limite(): void
    {
        $this->ingresar();
        $this->assertSame('01:30', $this->marcar(TipoMarca::Salida, '2026-12-22 01:30')->jornada->salida_at->format('H:i'));
    }

    public function test_06_salida_fuera_del_limite(): void
    {
        $this->ingresar();
        $this->rechaza('Fuera de horario. Salida permitida de 16:30 a 01:30.', TipoMarca::Salida, '2026-12-22 01:31');
    }

    public function test_07_salida_sin_ingreso(): void
    {
        $e = $this->rechaza('Falta marcar ingreso.', TipoMarca::Salida, '2026-12-22 00:58');
        $this->assertFalse($e->fueraDeVentana);
    }

    public function test_08_segundo_ingreso(): void
    {
        $this->ingresar();
        $this->rechaza('Ya marcó ingreso a las 17:05.', TipoMarca::Ingreso, '2026-12-21 18:00');
    }

    public function test_08b_segunda_salida(): void
    {
        $this->ingresar();
        $this->salir();
        $this->rechaza('Ya marcó salida a las 00:58.', TipoMarca::Salida, '2026-12-22 01:05');
    }

    public function test_09_a_12_horas_extra(): void
    {
        foreach (['00:45', '01:30', '02:55', '03:20'] as $hora) {
            DB::table('jornadas')->delete();
            $this->ingresar();
            $this->salir();
            $r = $this->marcar(TipoMarca::Extra, "2026-12-22 $hora");

            $this->assertSame(1, $r->jornada->horas_extra, $hora);
            $this->assertFalse($r->salidaAutomatica);
            $this->assertSame("Horas extra registradas a las $hora.", $r->mensaje);
        }
    }

    public function test_13_extra_fuera_del_limite(): void
    {
        $this->ingresar();
        $this->salir();
        $this->rechaza('Fuera de horario. Extra permitida de 00:30 a 03:30.', TipoMarca::Extra, '2026-12-22 03:31');
    }

    public function test_14_extra_sin_salida_crea_salida_automatica(): void
    {
        $this->ingresar();
        $r = $this->marcar(TipoMarca::Extra, '2026-12-22 02:55');

        $this->assertSame(1, $r->jornada->horas_extra);
        $this->assertTrue($r->salidaAutomatica);
        $this->assertTrue($r->jornada->salida_automatica);
        $this->assertSame('2026-12-22 01:00', $r->jornada->salida_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-21', $r->jornada->fecha->toDateString());
        $this->assertSame('Horas extra registradas a las 02:55. Salida completada a las 01:00.', $r->mensaje);
        $this->assertSame(
            [['ingreso', 'qr'], ['salida', 'automatica'], ['horas_extras', 'qr']],
            $r->jornada->marcas()->orderBy('id')->get()->map(fn (Marca $m) => [$m->tipo->value, $m->origen->value])->all()
        );
    }

    public function test_14b_la_salida_automatica_nunca_es_anterior_al_ingreso(): void
    {
        $this->marcar(TipoMarca::Ingreso, '2026-12-22 01:10', fecha: '2026-12-21', motivo: 'Llegó tarde');
        $r = $this->marcar(TipoMarca::Extra, '2026-12-22 02:55');

        $this->assertSame('01:10', $r->jornada->salida_at->format('H:i'));
        $this->assertSame(1, $r->jornada->horas_extra);
    }

    public function test_15_extra_sin_ingreso(): void
    {
        $this->rechaza('Falta marcar ingreso.', TipoMarca::Extra, '2026-12-22 02:55');
    }

    public function test_16_una_sola_extra_por_jornada(): void
    {
        $this->ingresar();
        $this->marcar(TipoMarca::Extra, '2026-12-22 00:45');
        $this->rechaza('Ya marcó horas extra a las 00:45.', TipoMarca::Extra, '2026-12-22 02:55');
    }

    public function test_16b_salida_real_reemplaza_la_automatica(): void
    {
        $this->ingresar();
        $this->marcar(TipoMarca::Extra, '2026-12-22 00:45');
        $r = $this->marcar(TipoMarca::Salida, '2026-12-22 00:50');

        $this->assertSame('00:50', $r->jornada->salida_at->format('H:i'));
        $this->assertFalse($r->jornada->salida_automatica);
        $this->assertSame(1, $r->jornada->horas_extra);
    }

    public function test_16c_la_salida_real_se_marca_una_sola_vez(): void
    {
        $this->ingresar();
        $this->marcar(TipoMarca::Extra, '2026-12-22 01:10');
        $this->marcar(TipoMarca::Salida, '2026-12-22 01:12');
        $this->rechaza('Ya marcó salida a las 01:12.', TipoMarca::Salida, '2026-12-22 01:15');
    }

    public function test_17_la_noche_siguiente_es_otra_jornada(): void
    {
        $this->ingresar();
        $this->salir();
        $r = $this->marcar(TipoMarca::Ingreso, '2026-12-22 16:45');

        $this->assertSame('2026-12-22', $r->jornada->fecha->toDateString());
        $this->assertSame(2, Jornada::count());
    }

    public function test_18_turno_dia_en_ambos_limites(): void
    {
        $this->usarTurnoDia();
        $this->ingresar('2026-12-21 06:30');
        $r = $this->marcar(TipoMarca::Salida, '2026-12-21 16:30');

        $this->assertSame('2026-12-21', $r->jornada->fecha->toDateString());
    }

    public function test_19_turno_sin_extras(): void
    {
        $this->usarTurnoDia();
        $this->ingresar('2026-12-21 07:00');
        $this->salir('2026-12-21 16:00');
        $e = $this->rechaza('Este turno no tiene horas extra.', TipoMarca::Extra, '2026-12-21 16:20');
        $this->assertFalse($e->fueraDeVentana);
    }

    // ---- Trabajador y turno --------------------------------------------------

    public function test_encuentra_el_rut_escrito_con_puntos_minuscula_o_sin_guion(): void
    {
        $this->crearTrabajador($this->noche, '12345678-K');

        foreach (['12.345.678-k', ' 12345678k '] as $i => $escrito) {
            $r = $this->marcar([TipoMarca::Ingreso, TipoMarca::Salida][$i], '2026-12-21 17:0'.$i, $escrito);
            $this->assertSame('12.345.678-K', $r->jornada->trabajador->rut);
        }
    }

    public function test_trabajador_no_encontrado(): void
    {
        $this->rechaza('Trabajador no encontrado.', TipoMarca::Ingreso, '2026-12-21 17:00', '11111111-1');
    }

    public function test_empresa_desactivada(): void
    {
        $this->noche->empresa->forceFill(['is_active' => false])->save();
        $this->rechaza('La empresa está desactivada.', TipoMarca::Ingreso, '2026-12-21 17:00');
    }

    public function test_trabajador_sin_turno(): void
    {
        $this->ana->update(['turno_id' => null]);
        $this->rechaza('Trabajador sin turno asignado.', TipoMarca::Ingreso, '2026-12-21 17:00');
    }

    public function test_antes_de_la_fecha_de_ingreso_la_informa(): void
    {
        $this->crearTrabajador($this->noche, '11111111-1', fechaIngreso: '2027-01-05');
        $this->rechaza('Su fecha de ingreso es 05/01/2027.', TipoMarca::Ingreso, '2026-12-21 17:00', '11111111-1');
    }

    public function test_cambio_puntual_manda_solo_en_su_fecha(): void
    {
        $dia = $this->crearTurnoDia($this->noche->empresa);
        CambioTurno::create(['trabajador_id' => $this->ana->id, 'turno_id' => $dia->id, 'fecha' => '2026-12-22']);

        $this->ingresar('2026-12-21 17:00');
        $this->salir('2026-12-22 01:00');
        $this->assertSame($dia->id, $this->marcar(TipoMarca::Ingreso, '2026-12-22 07:00')->jornada->turno_id);
        $this->assertSame($this->noche->id, $this->marcar(TipoMarca::Ingreso, '2026-12-23 17:00')->jornada->turno_id);
    }

    public function test_salida_de_madrugada_va_a_la_noche_de_ayer_aunque_hoy_tenga_turno_dia(): void
    {
        $this->ingresar();
        $this->usarTurnoDia();
        $r = $this->marcar(TipoMarca::Salida, '2026-12-22 01:10');

        $this->assertSame('2026-12-21', $r->jornada->fecha->toDateString());
        $this->assertSame($this->noche->id, $r->jornada->turno_id);
    }

    public function test_dos_ventanas_abiertas_a_la_vez(): void
    {
        // Noche larga que termina 07:00 y, al día siguiente, turno día desde las 07:00.
        $larga = $this->noche->empresa->turnos()->create(['nombre' => 'Larga', 'hora_entrada' => '22:00', 'hora_salida' => '07:00']);
        $dia = $this->crearTurnoDia($this->noche->empresa);
        $this->ana->update(['turno_id' => $larga->id]);
        CambioTurno::create(['trabajador_id' => $this->ana->id, 'turno_id' => $dia->id, 'fecha' => '2026-12-22']);

        $this->ingresar('2026-12-21 22:00');
        $this->assertSame('2026-12-21', $this->marcar(TipoMarca::Salida, '2026-12-22 06:55')->jornada->fecha->toDateString());
        $this->assertSame('2026-12-22', $this->marcar(TipoMarca::Ingreso, '2026-12-22 06:58')->jornada->fecha->toDateString());
    }

    public function test_editar_el_turno_no_altera_una_jornada_en_curso(): void
    {
        $this->ingresar();
        $this->noche->update(['hora_salida' => '23:00', 'extras_hasta' => null]);

        $this->assertSame('2026-12-21', $this->marcar(TipoMarca::Salida, '2026-12-22 01:20')->jornada->fecha->toDateString());
    }

    // ---- Registro manual -----------------------------------------------------

    public function test_manual_fuera_de_ventana_con_motivo(): void
    {
        $this->ingresar();
        $r = $this->marcar(TipoMarca::Salida, '2026-12-22 01:45', fecha: '2026-12-21', motivo: 'Se cortó la luz');

        $this->assertSame('01:45', $r->jornada->salida_at->format('H:i'));
        $this->assertStringContainsString('Se cortó la luz', $r->jornada->nota);
    }

    public function test_manual_fuera_de_ventana_exige_motivo_y_orden(): void
    {
        $this->rechaza('Escribe un motivo.', TipoMarca::Ingreso, '2026-12-22 01:45', fecha: '2026-12-21', motivo: '  ');
        $this->rechaza('Falta marcar ingreso.', TipoMarca::Salida, '2026-12-22 01:45', fecha: '2026-12-21', motivo: 'Luz');
    }

    public function test_manual_no_admite_salida_anterior_al_ingreso(): void
    {
        $this->ingresar('2026-12-21 18:00');
        $this->rechaza('La salida no puede ser anterior al ingreso.', TipoMarca::Salida, '2026-12-21 17:30');
    }

    public function test_manual_no_admite_una_hora_lejana_a_la_jornada(): void
    {
        $this->rechaza('La hora no corresponde a esa jornada.', TipoMarca::Ingreso, '2026-12-25 10:00', fecha: '2026-12-21', motivo: 'Error');
    }

    // ---- Integridad ----------------------------------------------------------

    public function test_si_falla_la_marca_no_queda_jornada_a_medias(): void
    {
        Marca::creating(fn () => throw new \RuntimeException('falla simulada'));

        try {
            $this->ingresar();
            $this->fail('Debía propagar la falla.');
        } catch (\RuntimeException) {
            $this->assertSame(0, Jornada::count());
        } finally {
            Marca::flushEventListeners();
        }
    }

    public function test_turno_que_empieza_a_medianoche_acepta_a_quien_llega_antes(): void
    {
        $turno = $this->crearEmpresa('Medianoche')->turnos()->create(['nombre' => 'Trasnoche', 'hora_entrada' => '00:00', 'hora_salida' => '08:00']);
        $luis = $this->crearTrabajador($turno, '11111111-1');
        $registrar = fn (TipoMarca $tipo, string $hora) => app(RegistrarMarca::class)
            ->registrar($luis->rut, $tipo, $this->hora($hora), OrigenMarca::Qr)->jornada;

        $this->assertSame('2026-12-22', $registrar(TipoMarca::Ingreso, '2026-12-21 23:45')->fecha->toDateString());
        $jornada = $registrar(TipoMarca::Salida, '2026-12-22 08:05');
        $this->assertSame(['2026-12-22', 1], [$jornada->fecha->toDateString(), $luis->jornadas()->count()]);

        $this->assertSame('2026-12-22', TurnoVigente::fecha($turno, $this->hora('2026-12-21 23:45')));
        $this->assertSame('2026-12-21', TurnoVigente::fecha($turno, $this->hora('2026-12-21 23:20')));
    }
}
