@props(['nombre'])
@php
    $trazos = [
        'mas' => 'M4 12h1m6 0h1m6 0h1',
        'flecha' => 'M4 12h16m-6-6 6 6-6 6',
        'faltan' => 'M10 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM3 21a7 7 0 0 1 14 0M17 10h5',
        'ajustes' => 'M3 6h4m4 0h10M3 18h10m4 0h4M7 3h4v6H7zM13 15h4v6h-4z',
        'respaldos' => 'M4 4h16v6H4zM4 14h16v6H4zM7 7h1M7 17h1',
        'actividad' => 'M2 12h5l3-8 4 16 3-8h5',
        'ayuda' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM9 9a3 3 0 1 1 5 2l-2 2v1m0 3h.01',
        'inicio' => 'M3 11l9-8 9 8v9a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z',
        'marcar' => 'M4 8V4h4M16 4h4v4M20 16v4h-4M8 20H4v-4M8 8h3v3H8zM13 13h3v3h-3zM14 8h2M8 14v2',
        'personas' => 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21a7 7 0 0 1 14 0M17 4a4 4 0 0 1 0 7M18 14a7 7 0 0 1 4 7',
        'historial' => 'M5 4h14v17H5zM9 2v4M15 2v4M8 11h8M8 15h5',
        'turnos' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 7v5l3 2',
        'buscar' => 'M10.5 18a7.5 7.5 0 1 0 0-15 7.5 7.5 0 0 0 0 15zM16 16l5 5',
        'antes' => 'M15 5l-7 7 7 7',
        'despues' => 'M9 5l7 7-7 7',
        'cuenta' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0',
    ];
@endphp
<svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $trazos[$nombre] }}"/></svg>
