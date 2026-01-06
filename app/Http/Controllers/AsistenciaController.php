<?php

namespace App\Http\Controllers;

use App\Models\RegistroAsistencia;
use App\Models\ConfiguracionTurno;
use App\Models\Trabajador;
use App\Models\Empresa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Carbon\Carbon;

class AsistenciaController extends Controller
{
    // ===================================================================
    // CONSTANTES DE CLASE
    // ===================================================================
    const TIPO_INGRESO      = 'ingreso';
    const TIPO_SALIDA       = 'salida';
    const TIPO_HORAS_EXTRAS = 'horas_extras';
    const TURNO_DIA_LOGICA  = 'dia';
    const TURNO_NOCHE_LOGICA = 'noche';
    const TURNO_DIA_DB      = 'Día';
    const TURNO_NOCHE_DB    = 'Noche';
    
    public function index()
    {
        $empresas = Empresa::where('is_active', 1)->orderBy('nombre')->get();
        return view('registro_asistencia', ['empresas' => $empresas]);
    }

    public function registrar(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'rut' => 'required|string',
            'tipo' => 'required|string|in:ingreso,salida,horas_extras'
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Datos incompletos.'], 422);
        }

        DB::beginTransaction();

        try {
            $rut = $request->rut;
            $tipo = $request->tipo;
            
            $trabajador = Trabajador::where('rut', $rut)->first();
            if (!$trabajador) {
                throw new \Exception('El trabajador no existe en la base de datos.');
            }

            $turno_logica = $this->normalizarTurno($trabajador->turno);

            $configTurno = ConfiguracionTurno::where('empresa_id', $trabajador->empresa_id)
                                             ->where('nombre_turno', $turno_logica)
                                             ->first();

            if (!$configTurno) {
                throw new \Exception("No se encontraron horarios para el turno '$turno_logica' en la empresa asignada.");
            }

            $horaActual = Carbon::now('America/Santiago');
            $fechaRegistro = $this->obtenerFechaContable($turno_logica, $horaActual, $trabajador->empresa_id);

            if ($tipo === self::TIPO_INGRESO || $tipo === self::TIPO_SALIDA) {
                $inicioTurno = Carbon::createFromTimeString($configTurno->inicio_turno);
                $finTurno = Carbon::createFromTimeString($configTurno->fin_turno);
                
                $inicioValidacion = $fechaRegistro->copy()->setTimeFrom($inicioTurno);
                $finValidacion = $fechaRegistro->copy()->setTimeFrom($finTurno);

                if ($finValidacion->lt($inicioValidacion)) {
                    $finValidacion->addDay();
                }
                
                if (!$horaActual->between($inicioValidacion, $finValidacion)) {
                    throw new \Exception('Registro fuera del horario permitido (' . $inicioTurno->format('H:i') . ' - ' . $finTurno->format('H:i') . ').');
                }
            }

            $tipoParaDB = strtoupper(str_replace('_', ' ', $tipo));
            
            if ($tipo === self::TIPO_INGRESO) {
                if (RegistroAsistencia::existeRegistro($rut, $fechaRegistro->format('Y-m-d'), 'INGRESO')) {
                    throw new \Exception('Ya existe un registro de INGRESO para este turno.');
                }
            } 
            elseif ($tipo === self::TIPO_SALIDA) {
                if (!RegistroAsistencia::existeRegistro($rut, $fechaRegistro->format('Y-m-d'), 'INGRESO')) {
                    throw new \Exception('No se puede registrar una SALIDA sin un INGRESO previo en el mismo turno.');
                }
                if (RegistroAsistencia::existeRegistro($rut, $fechaRegistro->format('Y-m-d'), 'SALIDA')) {
                    throw new \Exception('Ya existe un registro de SALIDA para este turno.');
                }
            } 
            elseif ($tipo === self::TIPO_HORAS_EXTRAS) {
                if (!RegistroAsistencia::existeRegistro($rut, $fechaRegistro->format('Y-m-d'), 'SALIDA')) {
                    throw new \Exception('No se puede registrar HORAS EXTRAS sin una SALIDA previa.');
                }
                if (RegistroAsistencia::existeRegistro($rut, $fechaRegistro->format('Y-m-d'), 'HORAS EXTRAS')) {
                    throw new \Exception('Ya existe un registro de HORAS EXTRAS para este turno.');
                }

                $inicioHorasExtrasTime = Carbon::createFromTimeString($configTurno->inicio_horas_extras);
                $finHorasExtrasTime = Carbon::createFromTimeString($configTurno->fin_horas_extras);
                
                if ($turno_logica === self::TURNO_DIA_LOGICA) {
                    if ($finHorasExtrasTime->lte($inicioHorasExtrasTime) && !$finHorasExtrasTime->isMidnight()) {
                        throw new \Exception("Configuración inválida para el turno de día: El fin de las horas extras debe ser posterior al inicio.");
                    }
                    $inicioValidacion = $fechaRegistro->copy()->setTimeFrom($inicioHorasExtrasTime);
                    $finValidacion = $fechaRegistro->copy()->setTimeFrom($finHorasExtrasTime);

                    if ($finValidacion->lt($inicioValidacion)) {
                        $finValidacion->addDay();
                    }

                } else { 
                    if ($inicioHorasExtrasTime->hour >= 12) {
                        throw new \Exception("Configuración inválida: El inicio de las horas extras del turno noche debe ser después de la medianoche (ej: 02:00).");
                    }
                    $inicioValidacion = $fechaRegistro->copy()->addDay()->setTimeFrom($inicioHorasExtrasTime);
                    $finValidacion = $fechaRegistro->copy()->addDay()->setTimeFrom($finHorasExtrasTime);
                }

                if (!$horaActual->between($inicioValidacion, $finValidacion)) {
                    throw new \Exception('Registro fuera del horario de HORAS EXTRAS (' . $inicioHorasExtrasTime->format('H:i') . ' - ' . $finHorasExtrasTime->format('H:i') . ').');
                }
            }
            
            RegistroAsistencia::create([
                'rut' => $rut,
                'fecha' => $fechaRegistro->format('Y-m-d'),
                'hora' => $horaActual->format('H:i:s'),
                'tipo' => $tipoParaDB
            ]);
            
            DB::commit();

            // ✅ --- INICIO: CAMBIO EN LA RESPUESTA JSON DEL REGISTRO NORMAL ---
            $nombreTrabajador = ucwords(strtolower($trabajador->nombres));
            $apellidosTrabajador = ucwords(strtolower($trabajador->apellidos));

            return response()->json([
                'success' => true,
                'data' => [
                    'tipo' => $tipoParaDB,
                    'nombres' => $nombreTrabajador,
                    'apellidos' => $apellidosTrabajador,
                    'rut' => $trabajador->rut
                ]
            ], 201);
            // ✅ --- FIN: CAMBIO EN LA RESPUESTA JSON ---

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    public function registrarExtraordinario(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'rut' => 'required|string',
            'fecha' => 'required|date_format:Y-m-d',
            'hora' => 'required|date_format:H:i',
            'tipo' => 'required|string|in:ingreso,salida,horas_extras',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Datos inválidos o incompletos.'], 422);
        }

        DB::beginTransaction();

        try {
            $rut = $request->rut;
            $fechaManual = $request->fecha;
            $horaManual = $request->hora;
            $tipo = $request->tipo;
            
            $trabajador = Trabajador::where('rut', $rut)->first();
            if (!$trabajador) {
                throw new \Exception('El trabajador no existe en la base de datos.');
            }

            $turno_logica = $this->normalizarTurno($trabajador->turno);
            $configTurno = ConfiguracionTurno::where('empresa_id', $trabajador->empresa_id)
                                             ->where('nombre_turno', $turno_logica)
                                             ->first();

            if (!$configTurno) {
                throw new \Exception("No se encontraron horarios para el turno '$turno_logica' en la empresa asignada.");
            }

            $horaRegistroManual = Carbon::createFromFormat('Y-m-d H:i', "$fechaManual $horaManual", 'America/Santiago');
            
            $fechaContable = $this->obtenerFechaContableManual($turno_logica, $horaRegistroManual, $trabajador->empresa_id);

            if ($tipo === self::TIPO_INGRESO || $tipo === self::TIPO_SALIDA) {
                $inicioTurno = Carbon::createFromTimeString($configTurno->inicio_turno);
                $finTurno = Carbon::createFromTimeString($configTurno->fin_turno);
                
                $inicioValidacion = $fechaContable->copy()->setTimeFrom($inicioTurno);
                $finValidacion = $fechaContable->copy()->setTimeFrom($finTurno);

                if ($finValidacion->lt($inicioValidacion)) {
                    $finValidacion->addDay();
                }
                
                if (!$horaRegistroManual->between($inicioValidacion, $finValidacion)) {
                    throw new \Exception('El registro está fuera del horario del turno (' . $inicioTurno->format('H:i') . ' - ' . $finTurno->format('H:i') . ').');
                }
            }

            $tipoParaDB = strtoupper(str_replace('_', ' ', $tipo));
            $fechaContableStr = $fechaContable->format('Y-m-d');
            
            if ($tipo === self::TIPO_INGRESO) {
                if (RegistroAsistencia::existeRegistro($rut, $fechaContableStr, 'INGRESO')) {
                    throw new \Exception('Ya existe un registro de INGRESO para este turno.');
                }
            } 
            elseif ($tipo === self::TIPO_SALIDA) {
                if (!RegistroAsistencia::existeRegistro($rut, $fechaContableStr, 'INGRESO')) {
                    throw new \Exception('No se puede registrar una SALIDA sin un INGRESO previo en el mismo turno.');
                }
                if (RegistroAsistencia::existeRegistro($rut, $fechaContableStr, 'SALIDA')) {
                    throw new \Exception('Ya existe un registro de SALIDA para este turno.');
                }
            } 
            
            RegistroAsistencia::create([
                'rut' => $rut,
                'fecha' => $fechaContableStr,
                'hora' => $horaRegistroManual->format('H:i:s'),
                'tipo' => $tipoParaDB
            ]);
            
            DB::commit();

            $nombreTrabajador = ucwords(strtolower($trabajador->nombres));
            $apellidosTrabajador = ucwords(strtolower($trabajador->apellidos));

            return response()->json([
                'success' => true,
                'message' => 'Registro Extraordinario Exitoso',
                'data' => [
                    'tipo' => $tipoParaDB,
                    'nombres' => $nombreTrabajador,
                    'apellidos' => $apellidosTrabajador,
                    'rut' => $trabajador->rut
                ]
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }


    public function buscarFaltantes(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'empresa_id' => 'required|integer|exists:empresas,id',
                'turno'      => 'required|string|in:dia,noche',
                'tipo'       => 'required|string|in:ingreso,salida,horas_extras',
            ]);
    
            if ($validator->fails()) {
                return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
            }
    
            $empresaId = $request->query('empresa_id');
            $turno_logica = $request->query('turno');
            $tipoAsistencia = $request->query('tipo');
            $horaActual = Carbon::now('America/Santiago');
            
            $fechaConsulta = $this->obtenerFechaContable($turno_logica, $horaActual, $empresaId);
            $fechaFormatted = $fechaConsulta->format('Y-m-d');
    
            $turnoDB = ($turno_logica === self::TURNO_DIA_LOGICA) ? self::TURNO_DIA_DB : self::TURNO_NOCHE_DB;
            
            $baseQuery = Trabajador::where('empresa_id', $empresaId)->where('turno', $turnoDB);

            $trabajadoresFaltantes = [];

            switch ($tipoAsistencia) {
                case self::TIPO_INGRESO:
                    $rutsConIngreso = RegistroAsistencia::where('fecha', $fechaFormatted)->where('tipo', 'INGRESO')->pluck('rut');
                    $trabajadoresFaltantes = (clone $baseQuery)->whereNotIn('rut', $rutsConIngreso)->get(['nombres', 'apellidos', 'rut', 'turno']);
                    break;

                case self::TIPO_SALIDA:
                    $rutsConIngreso = RegistroAsistencia::where('fecha', $fechaFormatted)->where('tipo', 'INGRESO')->pluck('rut');
                    $rutsConSalida = RegistroAsistencia::where('fecha', $fechaFormatted)->where('tipo', 'SALIDA')->pluck('rut');
                    $trabajadoresFaltantes = (clone $baseQuery)
                        ->whereIn('rut', $rutsConIngreso)
                        ->whereNotIn('rut', $rutsConSalida)
                        ->get(['nombres', 'apellidos', 'rut', 'turno']);
                    break;

                case self::TIPO_HORAS_EXTRAS:
                    $rutsConSalida = RegistroAsistencia::where('fecha', $fechaFormatted)->where('tipo', 'SALIDA')->pluck('rut');
                    $rutsConHorasExtras = RegistroAsistencia::where('fecha', $fechaFormatted)->where('tipo', 'HORAS EXTRAS')->pluck('rut');
                    $trabajadoresFaltantes = (clone $baseQuery)
                        ->whereIn('rut', $rutsConSalida)
                        ->whereNotIn('rut', $rutsConHorasExtras)
                        ->get(['nombres', 'apellidos', 'rut', 'turno']);
                    break;
            }

            $totalTrabajadoresTurno = (clone $baseQuery)->count();
            $totalFaltantes = count($trabajadoresFaltantes);
    
            return response()->json([
                'success'              => true,
                'fecha_consulta'       => $fechaFormatted,
                'turno'                => $turno_logica,
                'tipo_registro'        => $tipoAsistencia,
                'total_trabajadores'   => $totalTrabajadoresTurno,
                'total_faltantes'      => $totalFaltantes,
                'trabajadores'         => $trabajadoresFaltantes,
            ], 200);
    
        } catch (\Exception $e) {
            Log::error('Error en buscarFaltantes: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Error al buscar faltantes.'], 500);
        }
    }

    private function obtenerFechaContable(string $turno_logica, Carbon $ahora, int $empresa_id): Carbon
    {
        if ($turno_logica === self::TURNO_NOCHE_LOGICA) {
            $configDia = ConfiguracionTurno::where('empresa_id', $empresa_id)
                                          ->where('nombre_turno', self::TURNO_DIA_LOGICA)
                                          ->first();
            
            $horaInicioTurnoDia = $configDia ? Carbon::createFromTimeString($configDia->inicio_turno)->hour : 4;
            
            if ($ahora->hour >= 0 && $ahora->hour < $horaInicioTurnoDia) {
                return $ahora->copy()->subDay()->startOfDay();
            }
        }
        return $ahora->copy()->startOfDay();
    }

    private function obtenerFechaContableManual(string $turno_logica, Carbon $horaRegistro, int $empresa_id): Carbon
    {
        $fechaBase = $horaRegistro->copy()->startOfDay();

        if ($turno_logica === self::TURNO_NOCHE_LOGICA) {
            $configDia = ConfiguracionTurno::where('empresa_id', $empresa_id)
                                          ->where('nombre_turno', self::TURNO_DIA_LOGICA)
                                          ->first();
            
            $horaInicioTurnoDia = $configDia ? Carbon::createFromTimeString($configDia->inicio_turno)->hour : 4;
            
            if ($horaRegistro->hour >= 0 && $horaRegistro->hour < $horaInicioTurnoDia) {
                return $fechaBase->subDay();
            }
        }
        return $fechaBase;
    }

    private function normalizarTurno(string $turno): string
    {
        return str_replace('-', '', Str::slug($turno));
    }
}

