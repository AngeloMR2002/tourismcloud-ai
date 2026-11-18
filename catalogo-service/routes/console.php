<?php

use App\Modules\Atractivos\Services\CargasAtractivo;
use App\Modules\Establecimientos\Services\CargasEstablecimiento;
use App\Modules\Rutas\Services\CargasRuta;
use Illuminate\Console\Scheduling\CacheEventMutex;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('establecimientos:limpiar-cargas', function (CargasEstablecimiento $cargas): void {
    $this->info('Cargas temporales eliminadas: '.$cargas->limpiar());
})->purpose('Elimina cargas de Establecimientos caducadas o consumidas');

Schedule::command('establecimientos:limpiar-cargas')->hourly()
    ->preventOverlapsUsing((new CacheEventMutex(app(CacheFactory::class)))->useStore('file'));

Artisan::command('atractivos:limpiar-cargas', function (CargasAtractivo $cargas): void {
    $this->info('Cargas temporales eliminadas: '.$cargas->limpiar());
})->purpose('Elimina cargas de Atractivos caducadas o consumidas');

Schedule::command('atractivos:limpiar-cargas')->hourly()
    ->preventOverlapsUsing((new CacheEventMutex(app(CacheFactory::class)))->useStore('file'));

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('rutas:limpiar-cargas', function (CargasRuta $cargas): void {
    $this->info('Cargas temporales eliminadas: '.$cargas->limpiar());
})->purpose('Elimina portadas temporales de Rutas caducadas o consumidas');

Schedule::command('rutas:limpiar-cargas')->hourly()
    ->preventOverlapsUsing((new CacheEventMutex(app(CacheFactory::class)))->useStore('file'));
