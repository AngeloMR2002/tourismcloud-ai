<?php

namespace App\Modules\Usuarios\Models\Concerns;

/**
 * Plan Gratis/Pro con suscripción de Mercado Pago, común a las empresas y a los turistas. El plan Pro rige hasta el
 * final del día de vencimiento; después, se aplican los límites del plan Gratis sin borrar nada.
 *
 * Requiere las columnas plan, plan_vence_el (fecha), mp_suscripcion_id, mp_suscripcion_estado y mp_proximo_cobro_el.
 */
trait TienePlanPro
{
    public function planVigente(): string
    {
        return $this->plan === 'pro' && $this->plan_vence_el !== null && ! $this->plan_vence_el->endOfDay()->isPast()
            ? 'pro' : 'gratis';
    }

    public function proVencido(): bool
    {
        return $this->plan === 'pro' && $this->planVigente() === 'gratis';
    }

    /** Hay una suscripción que Mercado Pago sigue cobrando (o intentará cobrar) cada mes. */
    public function tieneSuscripcionActiva(): bool
    {
        return in_array($this->mp_suscripcion_estado, ['authorized', 'paused'], true);
    }

    /** Precio mensual del plan Pro, en soles. */
    public function precioPro(): float
    {
        return (float) static::PRECIO_PRO;
    }

    /** Identificador de quien paga en la suscripción de Mercado Pago (external_reference). */
    public function referenciaSuscripcion(): string
    {
        return static::PREFIJO_SUSCRIPCION.$this->getKey();
    }
}
