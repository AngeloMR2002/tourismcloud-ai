<?php

namespace App\Modules\GeneracionItinerarios\Providers;

use App\Modules\GeneracionItinerarios\Contracts\LLMException;

final class GeminiProvider extends ProveedorLLM
{
    public function generar(string $instrucciones, array $contexto): array
    {
        [$clave, $modelo] = $this->configuracion();
        $respuesta = $this->solicitar(
            'https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($modelo).':generateContent',
            ['x-goog-api-key' => $clave],
            [
                'systemInstruction' => ['parts' => [['text' => $instrucciones]]],
                'contents' => [['role' => 'user', 'parts' => [['text' => $this->contextoJson($contexto)]]]],
                'generationConfig' => ['responseMimeType' => 'application/json', 'responseJsonSchema' => $this->esquema()],
            ],
        );

        $uso = $respuesta['usageMetadata'] ?? [];
        $this->registrarConsumo($uso['promptTokenCount'] ?? null, $uso['candidatesTokenCount'] ?? null, $uso['thoughtsTokenCount'] ?? null);

        $candidato = $respuesta['candidates'][0] ?? [];
        $fin = $candidato['finishReason'] ?? null;
        if (isset($respuesta['promptFeedback']['blockReason']) || in_array($fin, ['SAFETY', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'SPII', 'RECITATION'], true)) {
            throw new LLMException($this->nombre(), 'contenido_rechazado', permiteRespaldo: false);
        }
        if ($fin !== 'STOP') {
            throw new LLMException($this->nombre(), 'respuesta_incompleta', permiteRespaldo: true);
        }

        $texto = '';
        foreach ($candidato['content']['parts'] ?? [] as $parte) {
            if (is_string($parte['text'] ?? null) && ! ($parte['thought'] ?? false)) {
                $texto .= $parte['text'];
            }
        }

        return $this->normalizar($texto);
    }

    public function nombre(): string
    {
        return 'gemini';
    }
}
