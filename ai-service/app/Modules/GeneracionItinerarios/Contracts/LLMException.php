<?php

namespace App\Modules\GeneracionItinerarios\Contracts;

use RuntimeException;

final class LLMException extends RuntimeException
{
    public function __construct(
        public readonly string $proveedor,
        public readonly string $motivo,
        public readonly bool $permiteRespaldo = false,
        public readonly bool $permiteAlternativaDeterminista = false,
    ) {
        parent::__construct("No se pudo obtener una respuesta de $proveedor ($motivo).");
    }
}
