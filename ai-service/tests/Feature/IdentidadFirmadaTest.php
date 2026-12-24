<?php

namespace Tests\Feature;

use App\Modules\SolicitudesIA\Repositories\SolicitudIARepository;
use Firebase\JWT\JWT;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class IdentidadFirmadaTest extends TestCase
{
    private const RUTA = '/api/ia/recomendaciones';

    private const DATOS = ['categorias' => [], 'presupuesto' => null, 'atractivos' => [], 'actividades' => []];

    public function test_una_afirmacion_solo_se_puede_usar_una_vez(): void
    {
        $token = $this->tokenIdentidad('POST', self::RUTA, json_encode(self::DATOS));

        $this->enviarFirmado('POST', self::RUTA, self::DATOS, token: $token)->assertOk();
        $this->enviarFirmado('POST', self::RUTA, self::DATOS, token: $token)->assertUnauthorized()
            ->assertJsonPath('error.codigo', 'identidad_no_autenticada');
    }

    public function test_rechaza_un_cuerpo_distinto_del_firmado(): void
    {
        $token = $this->tokenIdentidad('POST', self::RUTA, json_encode(self::DATOS));

        $this->enviarFirmado('POST', self::RUTA, ['presupuesto' => 1] + self::DATOS, token: $token)->assertUnauthorized();
    }

    /** @param  array<string, mixed>  $afirmacion */
    #[DataProvider('afirmacionesInvalidas')]
    public function test_rechaza_afirmaciones_no_destinadas_a_este_servicio_o_mal_formadas(array $afirmacion): void
    {
        $this->enviarFirmado('POST', self::RUTA, self::DATOS, $afirmacion)->assertUnauthorized();
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function afirmacionesInvalidas(): array
    {
        return [
            'emitida para itinerary-service' => [['aud' => 'tourismcloud-itinerary']],
            'emisor desconocido' => [['iss' => 'otro-servicio']],
            'vencida' => [['iat' => time() - 120, 'exp' => time() - 60]],
            'organización no numérica' => [['org' => 'abc']],
            'otra ruta' => [['target' => '/api/ia/admin/configuracion']],
        ];
    }

    public function test_rechaza_tokens_firmados_con_otro_secreto_o_sin_organizacion(): void
    {
        $cuerpo = json_encode(self::DATOS);
        $ahora = time();
        $afirmacion = [
            'ver' => 1, 'iss' => 'tourismcloud-monolito', 'aud' => 'tourismcloud-ai', 'sub' => '42',
            'rol' => 'turista', 'estado' => 'activo', 'org' => null, 'iat' => $ahora, 'exp' => $ahora + 30,
            'jti' => bin2hex(random_bytes(16)), 'method' => 'POST', 'target' => self::RUTA,
            'content_type' => 'application/json', 'body_sha256' => hash('sha256', $cuerpo),
        ];
        $firmar = fn (array $datos, string $secreto): string => JWT::encode($datos, $secreto, 'HS256', 'ai-v1', ['typ' => 'tourismcloud-admin+jwt']);
        $this->tokenIdentidad('POST', self::RUTA);

        $this->enviarFirmado('POST', self::RUTA, self::DATOS, token: $firmar($afirmacion, str_repeat('x', 48)))->assertUnauthorized();
        unset($afirmacion['org']);
        $this->enviarFirmado('POST', self::RUTA, self::DATOS, token: $firmar($afirmacion, self::SECRETO_IDENTIDAD))->assertUnauthorized();
    }

    public function test_responde_no_disponible_si_no_se_puede_registrar_la_afirmacion(): void
    {
        $this->mock(SolicitudIARepository::class)->shouldReceive('registrarAfirmacionUsada')
            ->andThrow(new RuntimeException('Firestore no disponible'));

        $this->enviarFirmado('POST', self::RUTA, self::DATOS)->assertServiceUnavailable()
            ->assertJsonPath('error.codigo', 'identidad_no_disponible');
    }

    public function test_responde_no_disponible_si_el_secreto_no_esta_configurado(): void
    {
        $token = $this->tokenIdentidad('POST', self::RUTA, json_encode(self::DATOS));
        config(['identidad_firmada.secreto' => null]);

        $this->enviarFirmado('POST', self::RUTA, self::DATOS, token: $token)->assertServiceUnavailable();
    }
}
