<?php

namespace App\Http\Middleware;

use App\Auth\RegistroAfirmacionesUsadas;
use App\Auth\VerificadorIdentidadFirmada;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use UnexpectedValueException;

final class AutenticarIdentidadFirmada
{
    public const string ATRIBUTO_IDENTIDAD = '_tourismcloud.identidad_verificada';

    public function __construct(private readonly VerificadorIdentidadFirmada $verificador) {}

    /** Personal que siempre trabaja dentro de una empresa. */
    private const array ROLES_DE_EMPRESA = ['administrador', 'operador_turistico', 'proveedor'];

    public function handle(#[SensitiveParameter] Request $request, Closure $next, string ...$roles): Response
    {
        $request->attributes->remove(self::ATRIBUTO_IDENTIDAD);
        $cabeceras = $request->headers->all('Authorization');

        if (count($cabeceras) !== 1 || ! is_string($cabeceras[0])
            || strlen($cabeceras[0]) > 8199
            || preg_match('/\ABearer ([A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+)\z/iD', $cabeceras[0], $coincidencias) !== 1) {
            return $this->noAutenticado();
        }

        try {
            $identidad = $this->verificador->verificar($coincidencias[1], $request);
        } catch (UnexpectedValueException $exception) {
            if (in_array($exception->getCode(), [
                VerificadorIdentidadFirmada::JWT_INVALIDO,
                RegistroAfirmacionesUsadas::AFIRMACION_REUTILIZADA,
            ], true)) {
                return $this->noAutenticado();
            }

            return $this->noDisponible();
        } catch (Throwable) {
            return $this->noDisponible();
        }

        if (! in_array($identidad->rol, $roles, true) || $identidad->estado !== 'activo') {
            return response()->json(['error' => [
                'codigo' => 'acceso_denegado',
                'mensaje' => 'La identidad no tiene permiso para esta operación.',
            ]], Response::HTTP_FORBIDDEN);
        }

        if (in_array($identidad->rol, self::ROLES_DE_EMPRESA, true) && $identidad->organizacion === null) {
            return response()->json(['error' => [
                'codigo' => 'empresa_requerida',
                'mensaje' => 'La cuenta debe pertenecer a una empresa.',
            ]], Response::HTTP_FORBIDDEN);
        }

        $request->attributes->set(self::ATRIBUTO_IDENTIDAD, $identidad);

        return $next($request);
    }

    private function noAutenticado(): JsonResponse
    {
        return response()->json([
            'error' => [
                'codigo' => 'identidad_no_autenticada',
                'mensaje' => 'Se requiere una identidad firmada válida.',
            ],
        ], Response::HTTP_UNAUTHORIZED, ['WWW-Authenticate' => 'Bearer']);
    }

    private function noDisponible(): JsonResponse
    {
        return response()->json([
            'error' => [
                'codigo' => 'identidad_no_disponible',
                'mensaje' => 'La verificación de identidad no está disponible temporalmente.',
            ],
        ], Response::HTTP_SERVICE_UNAVAILABLE);
    }
}
