<?php

namespace App\Services;

use App\Modules\Usuarios\Models\Usuario;
use DomainException;
use Firebase\JWT\JWT;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;
use LogicException;
use SensitiveParameter;
use UnexpectedValueException;

/**
 * Emite la afirmación de identidad de un solo uso hacia Catálogo. Cada firmador
 * valida antes su rol y su contrato de rutas; aquí solo se comprueba la
 * configuración y se codifica el JWT, incluida la empresa del usuario (`org`).
 */
final class EmisorIdentidadCatalogo
{
    /** @param array<string, string> $adicionales */
    public static function emitir(
        Usuario $usuario,
        string $metodo,
        string $destino,
        string $tipoContenido,
        #[SensitiveParameter] string $cuerpo,
        array $adicionales = [],
    ): string {
        $identificador = self::bigintPositivo($usuario->getAuthIdentifier());

        if ($identificador === null) {
            throw new LogicException('El identificador de sesión no es válido para Catálogo.');
        }

        $organizacion = $usuario->organizacion_id === null ? null : self::bigintPositivo($usuario->organizacion_id);

        if ($usuario->organizacion_id !== null && $organizacion === null) {
            throw new LogicException('La organización del usuario no es válida para Catálogo.');
        }

        if (! $usuario->perteneceAEmpresaActiva()) {
            throw new AuthorizationException('La empresa del usuario está desactivada.');
        }

        $configuracion = config('catalogo.identidad');
        $esperados = [
            'version' => 1, 'emisor' => 'tourismcloud-monolito', 'audiencia' => 'tourismcloud-catalogo',
            'algoritmo' => 'HS256', 'tipo' => 'tourismcloud-admin+jwt', 'identificador_clave' => 'catalogo-v1',
        ];

        if (! is_array($configuracion)) {
            throw new LogicException('La configuración de identidad de Catálogo no es válida.');
        }

        foreach ($esperados as $campo => $valor) {
            if (($configuracion[$campo] ?? null) !== $valor) {
                throw new LogicException('La configuración de identidad de Catálogo no es válida.');
            }
        }

        $secreto = $configuracion['secreto'] ?? null;
        $vigencia = $configuracion['vigencia'] ?? null;

        if (! is_string($secreto) || strlen($secreto) < 32 || trim($secreto) === ''
            || $secreto === config('app.key') || ! is_int($vigencia) || $vigencia < 1 || $vigencia > 30) {
            throw new LogicException('La configuración de identidad de Catálogo no es válida.');
        }

        $ahora = time();

        try {
            return JWT::encode([
                'ver' => 1,
                'iss' => $configuracion['emisor'],
                'aud' => $configuracion['audiencia'],
                'sub' => $identificador,
                'rol' => $usuario->rol,
                'estado' => $usuario->estado,
                'org' => $organizacion,
                'iat' => $ahora,
                'exp' => $ahora + $vigencia,
                'jti' => bin2hex(random_bytes(16)),
                'method' => $metodo,
                'target' => $destino,
                'content_type' => $tipoContenido,
                'body_sha256' => hash('sha256', $cuerpo),
                ...$adicionales,
            ], $secreto, 'HS256', 'catalogo-v1', ['typ' => 'tourismcloud-admin+jwt']);
        } catch (DomainException|InvalidArgumentException|UnexpectedValueException) {
            // No encadenar excepciones de la biblioteca que puedan retener datos sensibles.
            throw new LogicException('No se pudo generar la identidad firmada de Catálogo.');
        }
    }

    /** Normaliza un identificador a la representación decimal de un BIGINT positivo. */
    public static function bigintPositivo(mixed $valor): ?string
    {
        if (is_int($valor)) {
            $valor = (string) $valor;
        }

        if (! is_string($valor)
            || preg_match('/\A[1-9][0-9]{0,18}\z/D', $valor) !== 1
            || (strlen($valor) === 19 && strcmp($valor, '9223372036854775807') > 0)) {
            return null;
        }

        return $valor;
    }
}
