<?php

namespace App\Modules\Valoraciones\Services;

use App\Modules\Usuarios\Models\Usuario;
use DomainException;
use Firebase\JWT\JWT;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use InvalidArgumentException;
use LogicException;
use SensitiveParameter;
use UnexpectedValueException;

final class FirmadorValoracionesCatalogo
{
    /** La identidad procede exclusivamente del guard de sesión web del monolito. */
    public function firmar(
        #[SensitiveParameter] Request $request,
        string $metodo,
        string $destino,
        string $tipoContenido,
        #[SensitiveParameter] string $cuerpo,
    ): string {
        $usuario = $request->user('web');

        if (! $usuario instanceof Usuario || ! $usuario->exists) {
            throw new AuthenticationException('Se requiere una sesión autenticada.', ['web']);
        }

        if (! in_array($usuario->rol, ['turista', 'proveedor', 'operador_turistico', 'administrador'], true) || $usuario->estado !== 'activo') {
            throw new AuthorizationException('Se requiere un operador turístico activo.');
        }

        $identificador = $usuario->getAuthIdentifier();

        if (is_int($identificador)) {
            $identificador = (string) $identificador;
        }

        if (! is_string($identificador)
            || preg_match('/\A[1-9][0-9]{0,18}\z/D', $identificador) !== 1
            || (strlen($identificador) === 19 && strcmp($identificador, '9223372036854775807') > 0)) {
            throw new LogicException('El identificador de sesión no es válido para Catálogo.');
        }

        $moderacion = preg_match('~\A/api/moderacion/valoraciones/[1-9][0-9]{0,18}\z~D', $destino) === 1;
        if ($moderacion && ! $usuario->isAdmin()) {
            throw new AuthorizationException('Se requiere autorización de administrador.');
        }
        if ($tipoContenido !== 'application/json'
            || ! (($metodo === 'DELETE' && preg_match('~\A/api/(?:usuario|moderacion)/valoraciones/[1-9][0-9]{0,18}\z~D', $destino) === 1)
                || ($metodo === 'PUT' && preg_match('~\A/api/usuario/valoraciones/(?:atractivo|establecimiento)/[1-9][0-9]{0,18}\z~D', $destino) === 1)
                || ($metodo === 'GET' && preg_match('~\A/api/usuario/valoraciones/(?:atractivo|establecimiento)/[1-9][0-9]{0,18}/mia\z~D', $destino) === 1))) {
            throw new InvalidArgumentException('La petición no pertenece al contrato de Valoraciones.');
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

        if (! class_exists(JWT::class)) {
            throw new LogicException('La biblioteca JWT requerida no está disponible.');
        }

        $ahora = time();

        try {
            return JWT::encode([
                ...($moderacion ? ['accion' => 'valoraciones.eliminar_terceros'] : []),
                'ver' => 1,
                'iss' => $configuracion['emisor'],
                'aud' => $configuracion['audiencia'],
                'sub' => $identificador,
                'rol' => $usuario->rol,
                'estado' => $usuario->estado,
                'iat' => $ahora,
                'exp' => $ahora + $vigencia,
                'jti' => bin2hex(random_bytes(16)),
                'method' => $metodo,
                'target' => $destino,
                'content_type' => $tipoContenido,
                'body_sha256' => hash('sha256', $cuerpo),
            ], $secreto, 'HS256', 'catalogo-v1', ['typ' => 'tourismcloud-admin+jwt']);
        } catch (DomainException|InvalidArgumentException|UnexpectedValueException) {
            // No encadenar excepciones de la biblioteca que puedan retener datos sensibles.
            throw new LogicException('No se pudo generar la identidad firmada de Catálogo.');
        }
    }
}
