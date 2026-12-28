<?php

namespace App\Providers;

use App\Models\Ajustes;
use App\Models\Empresa;
use App\Models\Jornada;
use App\Models\Trabajador;
use App\Models\Turno;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AlcanceServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        View::composer(['layouts.*', 'Auth.*', 'inicio', 'ajustes'], fn ($vista) => $vista->with('ajustes', Ajustes::actual()));

        foreach ([Empresa::class, Jornada::class, Trabajador::class, Turno::class] as $modelo) {
            $modelo::addGlobalScope('empresa', function (Builder $consulta) {
                $ids = auth()->user()?->empresasPermitidas();
                if ($ids !== null) {
                    $columna = $consulta->getModel() instanceof Empresa ? 'id' : 'empresa_id';
                    $consulta->whereIn($consulta->qualifyColumn($columna), $ids);
                }
            });
        }
    }
}
