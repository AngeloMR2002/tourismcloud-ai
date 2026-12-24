<?php

namespace App\Auth;

final readonly class IdentidadVerificada
{
    public function __construct(
        public string $identificador,
        public string $rol,
        public string $estado,
        public ?string $organizacion = null,
        public ?string $accion = null,
    ) {}
}
