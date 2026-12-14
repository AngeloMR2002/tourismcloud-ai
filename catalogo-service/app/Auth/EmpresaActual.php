<?php

namespace App\Auth;

use Closure;
use InvalidArgumentException;

/**
 * Empresa (organización del backend) que delimita las consultas de la petición.
 * Sin empresa no hay alcance: administrador de plataforma, turistas, consola y seeders.
 */
final class EmpresaActual
{
    private ?string $organizacion = null;

    public function establecer(?string $organizacion): void
    {
        if ($organizacion !== null && ! self::esIdentificadorValido($organizacion)) {
            throw new InvalidArgumentException('La empresa indicada no es válida.');
        }

        $this->organizacion = $organizacion;
    }

    public function id(): ?string
    {
        return $this->organizacion;
    }

    /**
     * Ejecuta la operación con otra empresa actual (o sin alcance, con null) y
     * restaura la anterior al terminar.
     *
     * @template T
     *
     * @param  Closure(): T  $operacion
     * @return T
     */
    public function dentroDe(?string $organizacion, Closure $operacion): mixed
    {
        $anterior = $this->organizacion;
        $this->establecer($organizacion);

        try {
            return $operacion();
        } finally {
            $this->organizacion = $anterior;
        }
    }

    public static function esIdentificadorValido(mixed $valor): bool
    {
        return is_string($valor)
            && preg_match('/\A[1-9][0-9]{0,18}\z/D', $valor) === 1
            && (strlen($valor) < 19 || strcmp($valor, '9223372036854775807') <= 0);
    }
}
