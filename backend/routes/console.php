<?php

use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Models\Usuario;
use App\Modules\Usuarios\Services\RegistroEmpresas;
use App\Services\DirectorioEmpresas;
use App\Services\LimpiezaCacheCaducada;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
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

// Respaldo para demostraciones: el entorno de prueba de Mercado Pago puede rechazar los pagos por su antifraude.
// Sin botón en la interfaz; se ejecuta con el Job de tareas y queda en los registros. No toca la suscripción.
Artisan::command('planes:activar-pro {suscriptor : slug o ID de la empresa; con --turista, correo o ID del turista} {--dias=30 : días de vigencia} {--revertir : vuelve al plan Gratis} {--turista : el plan Pro de IA de un turista}',
    function (DirectorioEmpresas $directorio): int {
        $clave = (string) $this->argument('suscriptor');
        $id = ctype_digit($clave) ? (int) $clave : 0;
        $suscriptor = $this->option('turista')
            ? Usuario::query()->where('rol', 'turista')->where(fn ($consulta) => $consulta->where('email', $clave)->orWhere('id', $id))->first()
            : Organizacion::query()->where('slug', $clave)->orWhere('id', $id)->first();
        $dias = filter_var($this->option('dias'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 366]]);

        if ($suscriptor === null || (! $this->option('revertir') && $dias === false)) {
            $this->error($suscriptor === null
                ? ($this->option('turista') ? 'No existe ese turista.' : 'No existe esa empresa.')
                : 'Los días deben estar entre 1 y 366.');

            return 1;
        }

        $suscriptor->update($this->option('revertir')
            ? ['plan' => 'gratis', 'plan_vence_el' => null]
            : ['plan' => 'pro', 'plan_vence_el' => now()->addDays($dias)->toDateString()]);
        if ($suscriptor instanceof Organizacion) {
            $directorio->olvidar();
        }

        $mensaje = $this->option('revertir') ? 'Plan Gratis restablecido (demostración).' : 'Plan Pro activado para demostración.';
        Log::warning($mensaje, [
            ($suscriptor instanceof Usuario ? 'usuario' : 'organizacion') => $suscriptor->id,
            'vence_el' => $suscriptor->plan_vence_el?->toDateString(),
        ]);
        $nombre = $suscriptor instanceof Usuario ? trim($suscriptor->nombre.' '.$suscriptor->apellido) : $suscriptor->nombre;
        $this->info("{$nombre}: {$mensaje}".($suscriptor->plan_vence_el ? ' Vigente hasta el '.$suscriptor->plan_vence_el->format('d/m/Y').'.' : ''));

        return 0;
    })->purpose('Activa el plan Pro de una empresa o de un turista sin pago, solo como respaldo de una demostración');

// Una sola orden con todo el mantenimiento: la ejecuta cada hora el programador local, o una tarea de la nube
// (Cloud Scheduler + Cloud Run Job, o un CronJob de Kubernetes).
Artisan::command('mantenimiento:ejecutar', function (): int {
    return $this->call('cache:limpiar-caducada') | $this->call('empresas:limpiar-solicitudes');
})->purpose('Ejecuta una vez todas las tareas de mantenimiento del servicio');

// Bloqueo en la caché compartida: aunque haya varios programadores, solo uno ejecuta cada hora.
Schedule::command('mantenimiento:ejecutar')->hourly()->withoutOverlapping(55)->onOneServer();
