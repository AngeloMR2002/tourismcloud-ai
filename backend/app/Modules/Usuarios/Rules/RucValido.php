<?php

namespace App\Modules\Usuarios\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * RUC peruano: 11 dígitos, empieza en 10, 15, 17 o 20 y el último dígito es el verificador de SUNAT
 * (módulo 11 con pesos 5,4,3,2,7,6,5,4,3,2). No consulta a SUNAT: solo descarta números mal escritos.
 */
class RucValido implements ValidationRule
{
    /** Formato del RUC; el mismo CHECK existe en la base. */
    public const string PATRON = '/\A(10|15|17|20)[0-9]{9}\z/';

    private const array PESOS = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::esValido($value)) {
            $fail(__('company_registration.ruc_invalid'));
        }
    }

    public static function esValido(string $ruc): bool
    {
        return preg_match(self::PATRON, $ruc) === 1 && self::digitoVerificador(substr($ruc, 0, 10)) === (int) $ruc[10];
    }

    /** Dígito verificador para los 10 primeros dígitos de un RUC. */
    public static function digitoVerificador(string $diezDigitos): int
    {
        $suma = 0;
        foreach (self::PESOS as $posicion => $peso) {
            $suma += (int) $diezDigitos[$posicion] * $peso;
        }

        return (11 - $suma % 11) % 10;
    }

    /** Quita espacios y guiones que la persona escribe por costumbre. */
    public static function normalizar(mixed $valor): mixed
    {
        if (! is_string($valor)) {
            return $valor;
        }
        $ruc = preg_replace('/[\s\-.]/', '', $valor);

        return $ruc === '' ? null : $ruc;
    }
}
