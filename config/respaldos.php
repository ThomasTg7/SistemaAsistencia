<?php

return [
    'clave' => env('RESPALDOS_CLAVE'),
    'directorio' => storage_path('app/private/respaldos'),
    'identidad' => storage_path('app/private/identidad'),
    'bloqueo' => storage_path('framework/respaldos.lock'),
    'disco_replica' => env('RESPALDOS_REPLICA_DISK'),
    'espacio_minimo' => (int) env('RESPALDOS_ESPACIO_MINIMO', 0),
    'mysql_ensayo_url' => env('RESPALDOS_MYSQL_ENSAYO_URL'),
];
