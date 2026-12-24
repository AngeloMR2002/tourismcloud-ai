<?php

namespace App\Services;

/**
 * Empresa cuyo portal se está mostrando en esta petición: la de la URL (/e/{slug}) o, fuera de un
 * portal, la última que visitó el usuario o la empresa inicial. El catálogo público se filtra por ella.
 */
final class PortalActual
{
    private ?EmpresaPortal $empresa = null;

    private bool $desdeUrl = false;

    public function establecer(?EmpresaPortal $empresa, bool $desdeUrl = false): void
    {
        $this->empresa = $empresa;
        $this->desdeUrl = $desdeUrl;
    }

    public function empresa(): ?EmpresaPortal
    {
        return $this->empresa;
    }

    /** La petición entró por la dirección de un portal (/e/{slug}). */
    public function desdeUrl(): bool
    {
        return $this->desdeUrl;
    }

    public function organizacionId(): ?int
    {
        return $this->empresa?->id;
    }
}
