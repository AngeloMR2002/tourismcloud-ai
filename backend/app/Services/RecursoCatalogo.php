<?php

namespace App\Services;

use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Support\Fluent;

/** Datos de presentación remotos: no es un modelo persistente ni consulta la base local. */
class RecursoCatalogo extends Fluent implements UrlRoutable
{
    public function getAttribute(string $campo): mixed
    {
        return $this->get($campo);
    }

    public function getKey(): string
    {
        return (string) $this->id;
    }

    public function getRouteKey(): string
    {
        return $this->getKey();
    }

    public function getRouteKeyName(): string
    {
        return 'id';
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        return null;
    }

    public function resolveChildRouteBinding($childType, $value, $field): ?self
    {
        return null;
    }
}
