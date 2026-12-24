<?php

use App\Services\LimpiezaCacheCaducada;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('cache:limpiar-caducada', function (LimpiezaCacheCaducada $limpieza): void {
    foreach ($limpieza->limpiar(['database', 'afirmaciones']) as $tabla => $filas) {
        $this->info("{$tabla}: {$filas} filas caducadas eliminadas");
    }
})->purpose('Elimina las entradas caducadas de la caché y de los JWT ya usados');

// Una sola orden con todo el mantenimiento: la ejecuta cada hora el programador local, o una tarea de la nube
// (Cloud Scheduler + Cloud Run Job, o un CronJob de Kubernetes).
Artisan::command('mantenimiento:ejecutar', function (): int {
    return $this->call('cache:limpiar-caducada');
})->purpose('Ejecuta una vez todas las tareas de mantenimiento del servicio');

// Bloqueo en la caché compartida: aunque haya varios programadores, solo uno ejecuta cada hora.
Schedule::command('mantenimiento:ejecutar')->hourly()->withoutOverlapping(55)->onOneServer();
