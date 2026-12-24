<?php

namespace App\Models\Concerns;

use App\Auth\EmpresaActual;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Limita las consultas a la empresa actual y fija la empresa al crear. La empresa
 * nunca procede de los datos de la petición: sale de la identidad firmada o, en
 * los recursos hijos sin empresa actual, del destino al que pertenecen.
 */
trait PerteneceAEmpresa
{
    public static function bootPerteneceAEmpresa(): void
    {
        static::addGlobalScope('empresa', function (Builder $consulta): void {
            $organizacion = app(EmpresaActual::class)->id();

            if ($organizacion !== null) {
                $consulta->where($consulta->qualifyColumn('organizacion_id'), $organizacion);
            }
        });

        static::creating(function (Model $modelo): void {
            $actual = app(EmpresaActual::class)->id();

            if ($modelo->getAttribute('organizacion_id') === null) {
                $modelo->setAttribute('organizacion_id', $actual ?? $modelo->empresaPorDefecto());
            } elseif ($actual !== null && (string) $modelo->getAttribute('organizacion_id') !== $actual) {
                throw new LogicException('No se puede crear un recurso de otra empresa.');
            }

            if ($modelo->getAttribute('organizacion_id') === null) {
                throw new LogicException('El recurso requiere una empresa.');
            }
        });
    }

    /** Empresa que se asigna al crear sin empresa actual (consola, seeders). */
    protected function empresaPorDefecto(): int|string|null
    {
        return null;
    }
}
