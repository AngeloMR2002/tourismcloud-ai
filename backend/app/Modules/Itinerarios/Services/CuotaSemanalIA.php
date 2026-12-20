<?php

namespace App\Modules\Itinerarios\Services;

use App\Modules\Usuarios\Models\Usuario;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Itinerarios con IA por semana según el plan del turista: Gratis 3 y Pro 5. La semana empieza el lunes a las 00:00
 * (hora de Lima). Cada propuesta generada queda en generaciones_ia; una generación fallida no cuenta.
 */
final class CuotaSemanalIA
{
    public const array LIMITE = ['gratis' => 3, 'pro' => 5];

    public const string ZONA_HORARIA = 'America/Lima';

    public function limite(Usuario $turista): int
    {
        return self::LIMITE[$turista->planVigente()];
    }

    public function usadas(Usuario $turista): int
    {
        return DB::table('generaciones_ia')
            ->where('usuario_id', $turista->getKey())
            ->where('created_at', '>=', $this->inicioSemana())
            ->count();
    }

    public function restantes(Usuario $turista): int
    {
        return max(0, $this->limite($turista) - $this->usadas($turista));
    }

    /** Momento (en hora de Lima) en que la cuota vuelve a estar completa: el próximo lunes a las 00:00. */
    public function renuevaEl(): Carbon
    {
        return now(self::ZONA_HORARIA)->startOfWeek(Carbon::MONDAY)->addWeek();
    }

    /** Fecha de renovación para mostrar, en el idioma de la interfaz. */
    public function renovacionLegible(): string
    {
        return $this->renuevaEl()->locale(app()->getLocale())->isoFormat(__('tourist_plan.renewal_format'));
    }

    public function registrar(Usuario $turista): void
    {
        DB::table('generaciones_ia')->insert(['usuario_id' => $turista->getKey(), 'created_at' => now()]);
    }

    /** Inicio de la semana actual, convertido a la zona de la aplicación (UTC) para comparar con created_at. */
    private function inicioSemana(): Carbon
    {
        return now(self::ZONA_HORARIA)->startOfWeek(Carbon::MONDAY)->setTimezone(config('app.timezone'));
    }
}
