<?php

namespace App\Auth;

use DomainException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Request;
use RuntimeException;
use SensitiveParameter;
use stdClass;
use UnexpectedValueException;

final class VerificadorIdentidadFirmada
{
    public const int JWT_INVALIDO = 1001;

    public const int CONFIGURACION_INVALIDA = 2002;

    public function __construct(private readonly RegistroAfirmacionesUsadas $registro) {}

    /**
     * El token se recibe sin el prefijo Bearer. No se conservan excepciones de la
     * biblioteca: algunas contienen el payload completo de la afirmación.
     *
     * @throws UnexpectedValueException Si el JWT es inválido o ya fue consumido.
     * @throws RuntimeException Si falla la configuración o el almacén de consumo.
     */
    public function verificar(
        #[SensitiveParameter] ?string $token,
        #[SensitiveParameter] Request $peticion,
    ): IdentidadVerificada {
        if ($token === null || strlen($token) > 8192
            || preg_match('/\A[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\z/D', $token) !== 1) {
            $this->rechazar();
        }

        $configuracion = $this->configuracion();
        $ahora = time();
        $cabecera = new stdClass;

        // Aísla el reloj y la tolerancia de los estáticos globales de JWT.
        $decodificador = new class extends JWT
        {
            public static $leeway = 0;

            public static $timestamp = null;
        };
        $decodificador::$leeway = $configuracion['tolerancia_reloj'];
        $decodificador::$timestamp = $ahora;

        // Valida la forma de los objetos antes de invocar la verificación tipada.
        try {
            [$cabeceraCodificada, $payloadCodificado] = explode('.', $token);
            $cabeceraPrevia = JWT::jsonDecode(JWT::urlsafeB64Decode($cabeceraCodificada));
            $payloadPrevio = JWT::jsonDecode(JWT::urlsafeB64Decode($payloadCodificado));
        } catch (DomainException|UnexpectedValueException) {
            $this->rechazar();
        }

        if (! $cabeceraPrevia instanceof stdClass || ! $payloadPrevio instanceof stdClass
            || count(get_object_vars($cabeceraPrevia)) !== 3
            || ($cabeceraPrevia->alg ?? null) !== 'HS256'
            || ($cabeceraPrevia->typ ?? null) !== $configuracion['tipo']
            || ($cabeceraPrevia->kid ?? null) !== $configuracion['identificador_clave']) {
            $this->rechazar();
        }

        $clave = new Key($configuracion['secreto'], 'HS256');

        try {
            $afirmacion = $decodificador::decode(
                $token,
                $clave,
                $cabecera,
            );
        } catch (UnexpectedValueException) {
            $this->rechazar();
        }

        if (count(get_object_vars($cabecera)) !== 3
            || ($cabecera->alg ?? null) !== 'HS256'
            || ($cabecera->typ ?? null) !== $configuracion['tipo']
            || ($cabecera->kid ?? null) !== $configuracion['identificador_clave']) {
            $this->rechazar();
        }

        $this->validarCampos($afirmacion, $configuracion, $ahora);
        $this->validarPeticion($afirmacion, $peticion);

        $identidad = new IdentidadVerificada($afirmacion->sub, $afirmacion->rol, $afirmacion->estado, $afirmacion->org, $afirmacion->accion ?? null);

        $this->registro->consumir(
            $afirmacion->iss,
            $afirmacion->jti,
            $afirmacion->exp,
            $configuracion['tolerancia_reloj'],
        );

        return $identidad;
    }

    /** @return array<string, mixed> */
    private function configuracion(): array
    {
        $configuracion = config('identidad_firmada');
        $esperados = [
            'version' => 1,
            'emisor' => 'tourismcloud-monolito',
            'audiencia' => 'tourismcloud-catalogo',
            'algoritmo' => 'HS256',
            'tipo' => 'tourismcloud-admin+jwt',
            'identificador_clave' => 'catalogo-v1',
        ];

        if (! is_array($configuracion)) {
            throw new RuntimeException('Configuración de identidad inválida.', self::CONFIGURACION_INVALIDA);
        }

        foreach ($esperados as $campo => $valor) {
            if (($configuracion[$campo] ?? null) !== $valor) {
                throw new RuntimeException('Configuración de identidad inválida.', self::CONFIGURACION_INVALIDA);
            }
        }

        $vigencia = $configuracion['vigencia_maxima'] ?? null;
        $tolerancia = $configuracion['tolerancia_reloj'] ?? null;
        $secreto = $configuracion['secreto'] ?? null;

        if (! is_int($vigencia) || $vigencia < 1 || $vigencia > 30
            || ! is_int($tolerancia) || $tolerancia < 0 || $tolerancia > 5
            || ! is_string($secreto) || strlen($secreto) < 32
            || trim($secreto) === '' || $secreto === config('app.key')) {
            throw new RuntimeException('Configuración de identidad inválida.', self::CONFIGURACION_INVALIDA);
        }

        return $configuracion;
    }

    /** @param array<string, mixed> $configuracion */
    private function validarCampos(#[SensitiveParameter] stdClass $datos, #[SensitiveParameter] array $configuracion, int $ahora): void
    {
        $campos = ['ver', 'iss', 'aud', 'sub', 'rol', 'estado', 'org', 'iat', 'exp', 'jti', 'method', 'target', 'content_type', 'body_sha256'];
        $recibidos = get_object_vars($datos);

        if (array_key_exists('accion', $recibidos)) {
            if ($datos->accion !== 'valoraciones.eliminar_terceros'
                || ($datos->method ?? null) !== 'DELETE'
                || ! is_string($datos->target ?? null)
                || preg_match('~\A/api/moderacion/valoraciones/[1-9][0-9]{0,18}\z~D', $datos->target) !== 1) {
                $this->rechazar();
            }
            $campos[] = 'accion';
        }

        if (count($recibidos) !== count($campos) || array_diff($campos, array_keys($recibidos)) !== []) {
            $this->rechazar();
        }

        foreach (['iss', 'aud', 'sub', 'rol', 'estado', 'jti', 'method', 'target', 'content_type', 'body_sha256'] as $campo) {
            if (! is_string($datos->{$campo})) {
                $this->rechazar();
            }
        }

        if ($datos->ver !== 1 || $datos->iss !== $configuracion['emisor'] || $datos->aud !== $configuracion['audiencia']
            || preg_match('/\A[1-9][0-9]{0,18}\z/D', $datos->sub) !== 1
            || (strlen($datos->sub) === 19 && strcmp($datos->sub, '9223372036854775807') > 0)
            || ! in_array($datos->rol, ['administrador_plataforma', 'administrador', 'operador_turistico', 'proveedor', 'turista'], true)
            // El administrador de la plataforma nunca pertenece a una empresa.
            || ($datos->rol === 'administrador_plataforma' && $datos->org !== null)
            || ! in_array($datos->estado, ['activo', 'inactivo'], true)
            || ($datos->org !== null && (! is_string($datos->org) || preg_match('/\A[1-9][0-9]{0,18}\z/D', $datos->org) !== 1
                || (strlen($datos->org) === 19 && strcmp($datos->org, '9223372036854775807') > 0)))
            || preg_match('/\A[A-Za-z0-9_-]{22,128}\z/D', $datos->jti) !== 1
            || ! in_array($datos->method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'], true)
            || $datos->target === '' || strlen($datos->target) > 8192 || ! str_starts_with($datos->target, '/')
            || str_starts_with($datos->target, '//') || preg_match('/[\x00-\x20\x7f#]/', $datos->target) === 1
            || strlen($datos->content_type) > 255 || preg_match('/[\x00-\x1f\x7f]/', $datos->content_type) === 1
            || preg_match('/\A[a-f0-9]{64}\z/D', $datos->body_sha256) !== 1) {
            $this->rechazar();
        }

        $tolerancia = $configuracion['tolerancia_reloj'];

        if (! is_int($datos->iat) || ! is_int($datos->exp)
            || $datos->iat < 0 || $datos->exp <= $datos->iat
            || $datos->iat > $ahora + $tolerancia
            || $datos->exp <= $ahora - $tolerancia
            || $datos->exp - $datos->iat > $configuracion['vigencia_maxima']) {
            $this->rechazar();
        }
    }

    private function validarPeticion(#[SensitiveParameter] stdClass $datos, #[SensitiveParameter] Request $peticion): void
    {
        $tipoContenido = $peticion->headers->get('Content-Type', '') ?? '';
        $tipoMedio = strtolower(trim(explode(';', $tipoContenido)[0]));

        if ($peticion->headers->has('X-HTTP-METHOD-OVERRIDE')
            || $peticion->query->has('_method')
            || $peticion->request->has('_method')
            || ($peticion->isJson() && $peticion->json()->has('_method'))
            || $tipoMedio === 'multipart/form-data') {
            $this->rechazar();
        }

        $cuerpo = $peticion->getContent();

        if ($datos->method !== $peticion->getRealMethod()
            || $peticion->getMethod() !== $peticion->getRealMethod()
            || $datos->target !== $peticion->getRequestUri()
            || $datos->content_type !== $tipoContenido
            || ! is_string($cuerpo)
            || ! hash_equals($datos->body_sha256, hash('sha256', $cuerpo))) {
            $this->rechazar();
        }
    }

    private function rechazar(): never
    {
        throw new UnexpectedValueException('Afirmación inválida.', self::JWT_INVALIDO);
    }
}
