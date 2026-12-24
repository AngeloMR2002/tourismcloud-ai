<?php

namespace App\Modules\GeneracionItinerarios\Contracts;

interface LLMProviderInterface
{
    /**
     * Genera una respuesta independiente del formato nativo del proveedor.
     *
     * @param  array<string, mixed>  $contexto
     * @return array{resumen: string, intereses: list<string>, preferencias: list<string>, explicacion: string, destino: ?string, fecha_inicio: ?string, fecha_fin: ?string, dias: ?int, presupuesto_maximo: ?string, jornada_preferida: ?string, max_visitas_por_dia: ?int}
     *
     * @throws LLMException
     */
    public function generar(string $instrucciones, array $contexto): array;

    /** Identifica al proveedor de forma estable para la selección y el registro. */
    public function nombre(): string;
}
