<?php

namespace App\Modules\GeneracionItinerarios\Providers;

use App\Modules\GeneracionItinerarios\Contracts\LLMException;
use App\Modules\GeneracionItinerarios\Contracts\LLMProviderInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use JsonException;
use stdClass;

abstract class ProveedorLLM implements LLMProviderInterface
{
    public function __construct(private readonly ?string $modeloSeleccionado = null) {}

    /** Tokens que el proveedor informó en la última respuesta; se facturan aunque la respuesta se descarte. */
    private ?array $consumo = null;

    private const PROPIEDADES = [
        'resumen' => ['type' => 'string'],
        'intereses' => ['type' => 'array', 'items' => ['type' => 'string']],
        'preferencias' => ['type' => 'array', 'items' => ['type' => 'string']],
        'explicacion' => ['type' => 'string'],
        'destino' => ['type' => ['string', 'null']],
        'fecha_inicio' => ['type' => ['string', 'null']],
        'fecha_fin' => ['type' => ['string', 'null']],
        'dias' => ['type' => ['integer', 'null']],
        'presupuesto_maximo' => ['type' => ['string', 'null']],
        'jornada_preferida' => ['type' => ['string', 'null']],
        'max_visitas_por_dia' => ['type' => ['integer', 'null']],
    ];

    /** @return array{entrada: ?int, salida: ?int, razonamiento: ?int}|null */
    public function consumo(): ?array
    {
        return $this->consumo;
    }

    protected function registrarConsumo(mixed $entrada, mixed $salida, mixed $razonamiento): void
    {
        $entero = static fn (mixed $valor): ?int => is_int($valor) && $valor >= 0 ? $valor : null;
        $consumo = ['entrada' => $entero($entrada), 'salida' => $entero($salida), 'razonamiento' => $entero($razonamiento)];
        $this->consumo = array_filter($consumo, fn (?int $valor): bool => $valor !== null) === [] ? null : $consumo;
    }

    protected function esquema(): array
    {
        return [
            'type' => 'object',
            'properties' => self::PROPIEDADES,
            'required' => array_keys(self::PROPIEDADES),
            'additionalProperties' => false,
        ];
    }

    protected function configuracion(): array
    {
        $clave = config('ia.'.$this->nombre().'.clave');
        $modelo = $this->modeloSeleccionado ?? config('ia.'.$this->nombre().'.modelo');
        if (! is_string($clave) || trim($clave) === '' || ! is_string($modelo) || trim($modelo) === '') {
            throw new LLMException($this->nombre(), 'sin_configuracion');
        }

        return [trim($clave), trim($modelo)];
    }

    protected function contextoJson(array $contexto): string
    {
        try {
            return json_encode((object) $contexto, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        } catch (JsonException) {
            throw new LLMException($this->nombre(), 'contexto_invalido', permiteRespaldo: false);
        }
    }

    protected function solicitar(string $url, array $cabeceras, array $cuerpo): array
    {
        try {
            $respuesta = Http::acceptJson()->withHeaders($cabeceras)->withoutRedirecting()
                ->connectTimeout(3)->timeout(20)->post($url, $cuerpo);
        } catch (ConnectionException) {
            throw new LLMException($this->nombre(), 'conexion', permiteRespaldo: true);
        }

        if (! $respuesta->successful()) {
            $estado = $respuesta->status();
            $motivo = match (true) {
                in_array($estado, [401, 403], true) => 'autenticacion',
                $estado === 429 => 'limite',
                $estado === 408 || $estado >= 500 => 'servicio_no_disponible',
                default => 'solicitud_rechazada',
            };

            throw new LLMException($this->nombre(), $motivo, permiteRespaldo: in_array($motivo, ['limite', 'servicio_no_disponible'], true));
        }

        $datos = $respuesta->json();
        if (! is_array($datos)) {
            throw new LLMException($this->nombre(), 'respuesta_invalida', permiteRespaldo: true);
        }

        return $datos;
    }

    protected function normalizar(string $texto): array
    {
        try {
            $objeto = json_decode($texto, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new LLMException($this->nombre(), 'respuesta_invalida', permiteRespaldo: true);
        }

        $datos = $objeto instanceof stdClass ? get_object_vars($objeto) : [];
        if (count($datos) !== count(self::PROPIEDADES)) {
            throw new LLMException($this->nombre(), 'respuesta_invalida', permiteRespaldo: true);
        }

        $normalizado = [];
        foreach (self::PROPIEDADES as $campo => $regla) {
            if (! array_key_exists($campo, $datos)) {
                throw new LLMException($this->nombre(), 'respuesta_invalida', permiteRespaldo: true);
            }
            $valor = $datos[$campo];
            $tipo = match (true) {
                is_string($valor) => 'string',
                is_int($valor) => 'integer',
                is_array($valor) && array_filter($valor, fn ($elemento): bool => ! is_string($elemento)) === [] => 'array',
                $valor === null => 'null',
                default => '',
            };
            if (! in_array($tipo, (array) $regla['type'], true)) {
                throw new LLMException($this->nombre(), 'respuesta_invalida', permiteRespaldo: true);
            }
            $normalizado[$campo] = $valor;
        }

        return $normalizado;
    }
}
