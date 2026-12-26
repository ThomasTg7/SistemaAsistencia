<?php

namespace Tests\Concerns;

use App\Models\Empresa;
use App\Models\Trabajador;
use App\Models\Turno;
use App\Models\Usuario;
use Carbon\CarbonImmutable;

trait CreaAsistencia
{
    protected function crearEmpresa(string $nombre = 'Prize'): Empresa
    {
        return Empresa::create(['nombre' => $nombre]);
    }

    protected function crearTurnoNoche(Empresa $empresa): Turno
    {
        return $empresa->turnos()->create([
            'nombre' => 'Noche', 'hora_entrada' => '17:00', 'hora_salida' => '01:00', 'extras_hasta' => '03:00',
        ]);
    }

    protected function crearTurnoDia(Empresa $empresa): Turno
    {
        return $empresa->turnos()->create([
            'nombre' => 'Día', 'hora_entrada' => '07:00', 'hora_salida' => '16:00', 'extras_hasta' => null,
        ]);
    }

    protected function crearTrabajador(?Turno $turno, string $rut = '12345678-5', ?Empresa $empresa = null, string $fechaIngreso = '2026-12-01'): Trabajador
    {
        return Trabajador::create([
            'empresa_id' => $turno?->empresa_id ?? $empresa->id,
            'turno_id' => $turno?->id,
            'nombres' => 'Ana María',
            'apellidos' => 'Soto Pérez',
            'rut' => $rut,
            'fecha_ingreso' => $fechaIngreso,
        ]);
    }

    protected function crearUsuario(string $rol = 'admin'): Usuario
    {
        return Usuario::create([
            'usuario' => $rol, 'nombre' => ucfirst($rol), 'password' => 'clave-de-prueba', 'tipo_usuario' => $rol,
        ]);
    }

    /** Hora chilena: hora('2026-12-22 00:50'). */
    protected function hora(string $local): CarbonImmutable
    {
        return CarbonImmutable::parse($local, 'America/Santiago');
    }
}
