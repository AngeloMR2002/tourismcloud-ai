<?php

namespace App\Modules\GeneracionItinerarios\Services;

use Illuminate\Support\Str;

final class ContextoLLM
{
    private const LIMITE_OPCIONES = 100;

    private const LIMITE_VISITAS = 60;

    public function interpretar(array $datos, ?array $preferencias, array $opciones): array
    {
        $destinos = array_filter($opciones['destinos'] ?? [], fn (array $destino): bool => ($destino['estado'] ?? null) === 'activo');
        $categorias = $opciones['categorias'] ?? [];
        $formulario = $this->formulario($datos);
        if (isset($datos['destino_id'])) {
            $formulario['destino'] = array_column($destinos, 'nombre', 'id')[$datos['destino_id']] ?? null;
        }
        if (isset($datos['categorias_interes'])) {
            $nombres = array_column($categorias, 'nombre', 'id');
            $formulario['categorias'] = $this->nombres(array_map(
                fn (int $id): array => ['nombre' => $nombres[$id] ?? null],
                $datos['categorias_interes'],
            ));
        }

        return [
            // Sin correos ni teléfonos: no sirven para planificar y no deben salir hacia el proveedor.
            'indicaciones' => HistorialGeneracion::protegerTexto(trim($datos['indicaciones'])),
            'formulario' => $formulario,
            'preferencias_guardadas' => $this->preferencias($preferencias),
            'catalogo' => [
                'destinos' => $this->nombres($destinos),
                'categorias' => $this->nombres($categorias),
                'lista_parcial' => count($destinos) > self::LIMITE_OPCIONES
                    || count($categorias) > self::LIMITE_OPCIONES,
            ],
        ];
    }

    public function explicar(array $datos, array $contexto, array $propuesta): array
    {
        $catalogo = [
            'atractivo' => array_column($contexto['atractivos'], 'nombre', 'id'),
            'actividad' => array_column($contexto['actividades'], 'nombre', 'id'),
        ];
        $dias = [];
        $totalVisitas = $visitasEnviadas = 0;
        foreach ($propuesta['dias'] as $dia) {
            $visitas = [];
            foreach ($dia['items'] as $item) {
                $totalVisitas++;
                $nombre = $catalogo[$item['entidad_tipo']][$item['entidad_id']] ?? null;
                if (! is_string($nombre) || $visitasEnviadas >= self::LIMITE_VISITAS) {
                    continue;
                }

                $visitas[] = ['nombre' => Str::limit($nombre, 160), 'tipo' => $item['entidad_tipo']]
                    + array_intersect_key($item, array_flip(['hora_inicio', 'hora_fin', 'costo_estimado']));
                $visitasEnviadas++;
            }
            $dias[] = ['fecha' => $dia['fecha'], 'visitas' => $visitas];
        }

        return [
            'indicaciones' => HistorialGeneracion::protegerTexto(trim($datos['indicaciones'])),
            'formulario' => $this->formulario($datos),
            'preferencias_guardadas' => $this->preferencias($contexto['preferencias']),
            'catalogo' => ['destino' => Str::limit($contexto['destino']['nombre'] ?? '', 160)],
            'propuesta_calculada' => [
                'estado' => $propuesta['estado_propuesta'],
                'moneda' => $propuesta['moneda'],
                'presupuesto_maximo_aplicado' => $propuesta['presupuesto_maximo_aplicado'],
                'costo_total_estimado' => $propuesta['costo_total_estimado'],
                'dias' => $dias,
                'visitas_parciales' => $totalVisitas !== $visitasEnviadas,
                'advertencias' => array_values(array_unique(array_column($propuesta['advertencias'], 'codigo'))),
            ],
        ];
    }

    private function formulario(array $datos): array
    {
        return array_intersect_key($datos, array_flip(['fecha_inicio', 'fecha_fin', 'presupuesto_maximo', 'jornada_preferida']));
    }

    private function preferencias(?array $preferencias): array
    {
        return array_intersect_key($preferencias ?? [], array_flip([
            'presupuesto_max', 'dias_disponibles', 'hora_inicio_preferida', 'hora_fin_preferida',
        ])) + ['categorias' => $this->nombres($preferencias['categorias'] ?? [])];
    }

    private function nombres(array $registros): array
    {
        $nombres = array_filter(array_column($registros, 'nombre'), 'is_string');

        return array_map(fn (string $nombre): string => Str::limit($nombre, 160), array_slice(array_values(array_unique($nombres)), 0, self::LIMITE_OPCIONES));
    }
}
