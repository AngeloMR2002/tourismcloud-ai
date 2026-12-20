<?php

use App\Modules\Atractivos\Services\CargasAtractivo;
use App\Modules\Destinos\Services\PortadasDestino;
use App\Modules\Establecimientos\Services\CargasEstablecimiento;
use App\Modules\Rutas\Services\CargasRuta;
use App\Services\LimpiezaCacheCaducada;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('establecimientos:limpiar-cargas', function (CargasEstablecimiento $cargas): void {
    $this->info('Cargas temporales eliminadas: '.$cargas->limpiar());
})->purpose('Elimina cargas de Establecimientos caducadas o consumidas');

Artisan::command('atractivos:limpiar-cargas', function (CargasAtractivo $cargas): void {
    $this->info('Cargas temporales eliminadas: '.$cargas->limpiar());
})->purpose('Elimina cargas de Atractivos caducadas o consumidas');

Artisan::command('rutas:limpiar-cargas', function (CargasRuta $cargas): void {
    $this->info('Cargas temporales eliminadas: '.$cargas->limpiar());
})->purpose('Elimina portadas temporales de Rutas caducadas o consumidas');

Artisan::command('destinos:limpiar-cargas', function (PortadasDestino $portadas): void {
    $this->info('Cargas temporales eliminadas: '.$portadas->limpiar());
})->purpose('Elimina portadas temporales de Destinos caducadas o consumidas');

Artisan::command('cache:limpiar-caducada', function (LimpiezaCacheCaducada $limpieza): void {
    foreach ($limpieza->limpiar(['database', 'afirmaciones']) as $tabla => $filas) {
        $this->info("{$tabla}: {$filas} filas caducadas eliminadas");
    }
})->purpose('Elimina las entradas caducadas de la caché y de los JWT ya usados');

// Una sola orden con todo el mantenimiento: la ejecuta cada hora el programador local, o una tarea de la nube
// (Cloud Scheduler + Cloud Run Job, o un CronJob de Kubernetes). Si un paso falla, los demás se ejecutan igual.
Artisan::command('mantenimiento:ejecutar', function (): int {
    $fallos = 0;
    foreach (['atractivos:limpiar-cargas', 'establecimientos:limpiar-cargas', 'rutas:limpiar-cargas', 'destinos:limpiar-cargas', 'cache:limpiar-caducada'] as $orden) {
        try {
            $fallos += $this->call($orden) === 0 ? 0 : 1;
        } catch (Throwable $error) {
            report($error);
            $this->error("{$orden} falló: ".$error->getMessage());
            $fallos++;
        }
    }

    return $fallos === 0 ? 0 : 1;
})->purpose('Ejecuta una vez todas las tareas de mantenimiento del servicio');

// Bloqueo en la caché compartida: aunque haya varios programadores, solo uno ejecuta cada hora.
Schedule::command('mantenimiento:ejecutar')->hourly()->withoutOverlapping(55)->onOneServer();
