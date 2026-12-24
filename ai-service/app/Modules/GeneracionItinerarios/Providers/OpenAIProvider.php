<?php

namespace App\Modules\GeneracionItinerarios\Providers;

use App\Modules\GeneracionItinerarios\Contracts\LLMException;

final class OpenAIProvider extends ProveedorLLM
{
    public function generar(string $instrucciones, array $contexto): array
    {
        [$clave, $modelo] = $this->configuracion();
        $respuesta = $this->solicitar('https://api.openai.com/v1/responses', ['Authorization' => 'Bearer '.$clave], [
            'model' => $modelo,
            'instructions' => $instrucciones,
            'input' => [['role' => 'user', 'content' => $this->contextoJson($contexto)]],
            'store' => false,
            'text' => ['format' => [
                'type' => 'json_schema', 'name' => 'personalizacion_itinerario', 'strict' => true,
                'schema' => $this->esquema(),
            ]],
        ]);

        // output_tokens incluye el razonamiento: se separa para que «salida» signifique lo mismo que en Gemini.
        $uso = $respuesta['usage'] ?? [];
        $razonamiento = $uso['output_tokens_details']['reasoning_tokens'] ?? null;
        $salida = $uso['output_tokens'] ?? null;
        $this->registrarConsumo($uso['input_tokens'] ?? null, is_int($salida) && is_int($razonamiento) ? $salida - $razonamiento : $salida, $razonamiento);

        if (($respuesta['incomplete_details']['reason'] ?? null) === 'content_filter') {
            throw new LLMException($this->nombre(), 'contenido_rechazado', permiteRespaldo: false);
        }
        $texto = '';
        foreach ($respuesta['output'] ?? [] as $mensaje) {
            if (($mensaje['type'] ?? null) !== 'message' || ($mensaje['role'] ?? null) !== 'assistant') {
                continue;
            }
            foreach ($mensaje['content'] ?? [] as $parte) {
                if (($parte['type'] ?? null) === 'refusal') {
                    throw new LLMException($this->nombre(), 'contenido_rechazado', permiteRespaldo: false);
                }
                if (($parte['type'] ?? null) === 'output_text' && is_string($parte['text'] ?? null)) {
                    $texto .= $parte['text'];
                }
            }
        }
        if (($respuesta['status'] ?? null) !== 'completed') {
            throw new LLMException($this->nombre(), 'respuesta_incompleta', permiteRespaldo: true);
        }

        return $this->normalizar($texto);
    }

    public function nombre(): string
    {
        return 'openai';
    }
}
