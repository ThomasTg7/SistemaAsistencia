<?php

namespace App\Support;

class CatalogoPermisos
{
    public const GRUPOS = [
        'Marcar' => [
            'asistencia.marcar' => ['Marcar asistencia', 'Registrar por QR o RUT a la hora del servidor.'],
            'asistencia.faltantes' => ['Consultar faltantes', 'Consultar quién falta por marcar en un turno.'],
            'asistencia.extraordinaria' => ['Registrar marcajes extraordinarios', 'Elegir la fecha y hora de un marcaje.'],
        ],
        'Personas' => [
            'personas.ver' => ['Consultar personas', 'Abrir el listado y la ficha operativa.'],
            'personas.crear' => ['Crear personas', 'Registrar una persona con su empresa y turno.'],
            'personas.datos_privados' => ['Acceder a datos privados', 'Consultar datos bancarios, previsionales, de salud y contacto.'],
            'personas.credenciales' => ['Imprimir credenciales', 'Descargar e imprimir los códigos QR.'],
            'personas.editar' => ['Editar personas', 'Editar los datos de las personas.'],
            'personas.estado' => ['Cambiar el estado de personas', 'Dar de baja y reactivar personas.'],
            'personas.importar' => ['Importar personas', 'Crear personas desde una planilla.'],
            'personas.turnos' => ['Asignar turnos', 'Cambiar turnos habituales y por fecha.'],
        ],
        'Historial' => [
            'historial.ver' => ['Consultar historial', 'Consultar jornadas de asistencia.'],
            'historial.exportar' => ['Exportar historial', 'Descargar jornadas de asistencia en Excel.'],
            'historial.corregir' => ['Corregir jornadas', 'Corregir horas de entrada o salida.'],
            'historial.anular' => ['Anular jornadas', 'Anular jornadas y conservar sus marcas originales.'],
        ],
        'Turnos' => [
            'turnos.ver' => ['Consultar turnos', 'Consultar horarios y turnos por empresa.'],
            'turnos.gestionar' => ['Gestionar turnos', 'Crear, copiar, editar y cambiar el estado de turnos.'],
        ],
    ];

    public const REQUISITOS = [
        'asistencia.extraordinaria' => ['asistencia.marcar'],
        'personas.crear' => ['personas.ver'],
        'personas.datos_privados' => ['personas.ver'],
        'personas.credenciales' => ['personas.ver'],
        'personas.editar' => ['personas.ver'],
        'personas.estado' => ['personas.ver'],
        'personas.importar' => ['personas.ver'],
        'personas.turnos' => ['personas.ver'],
        'historial.exportar' => ['historial.ver'],
        'historial.corregir' => ['historial.ver'],
        'historial.anular' => ['historial.ver'],
        'turnos.gestionar' => ['turnos.ver'],
    ];

    public const COORDINADOR = [
        'asistencia.marcar', 'asistencia.faltantes', 'personas.ver', 'personas.crear',
        'personas.credenciales', 'historial.ver', 'turnos.ver',
    ];

    public static function acciones(): array
    {
        return array_merge(...array_values(self::GRUPOS));
    }

    public static function claves(): array
    {
        return array_keys(self::acciones());
    }
}
