<?php

use App\Modules\Usuarios\Services\RegistroEmpresas;
use App\Services\LimpiezaCacheCaducada;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('cache:limpiar-caducada', function (LimpiezaCacheCaducada $limpieza): void {
    foreach ($limpieza->limpiar(['database']) as $tabla => $filas) {
        $this->info("{$tabla}: {$filas} filas caducadas eliminadas");
    }
})->purpose('Elimina las entradas caducadas de la caché');

Artisan::command('empresas:limpiar-solicitudes', function (RegistroEmpresas $registro): void {
    $borradas = $registro->limpiarSolicitudes();
    $this->info("Solicitudes de empresa borradas: {$borradas['sin_confirmar']} sin confirmar, {$borradas['rechazadas']} rechazadas");
})->purpose('Borra las solicitudes de empresa sin confirmar (7 días) y las rechazadas (30 días)');

// Una sola orden con todo el mantenimiento: la ejecuta cada hora el programador local, o una tarea de la nube
// (Cloud Scheduler + Cloud Run Job, o un CronJob de Kubernetes).
Artisan::command('mantenimiento:ejecutar', function (): int {
    return $this->call('cache:limpiar-caducada') | $this->call('empresas:limpiar-solicitudes');
})->purpose('Ejecuta una vez todas las tareas de mantenimiento del servicio');

// Bloqueo en la caché compartida: aunque haya varios programadores, solo uno ejecuta cada hora.
Schedule::command('mantenimiento:ejecutar')->hourly()->withoutOverlapping(55)->onOneServer();
