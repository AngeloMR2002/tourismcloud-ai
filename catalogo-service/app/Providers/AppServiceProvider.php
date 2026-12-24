<?php

namespace App\Providers;

use App\Auth\EmpresaActual;
use App\Modules\Atractivos\Models\Atractivo;
use App\Modules\Establecimientos\Models\Establecimiento;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(EmpresaActual::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Context::add('servicio', 'catalogo-service');
        Relation::morphMap([
            'atractivo' => Atractivo::class,
            'establecimiento' => Establecimiento::class,
        ]);
    }
}
