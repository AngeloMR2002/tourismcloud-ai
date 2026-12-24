<?php

namespace App\Modules\Actividades\Services;

final class DatosActualizacionActividadCatalogo
{
    private const CAMPOS = [
        'destino_id',
        'nombre',
        'descripcion',
        'categorias',
        'horarios',
        'costo',
        'duracion_estimada_min',
        'latitud',
        'longitud',
        'estado',
    ];

    public function preparar(array $datosValidados): array
    {
        $datos = array_intersect_key(
            $datosValidados,
            array_flip(self::CAMPOS)
        );

        if (array_key_exists('horarios', $datos) && ! ($datosValidados['confirmar_horarios'] ?? false)) {
            $tieneHoras = collect($datos['horarios'])->contains(
                static fn ($horas): bool => filled($horas['abre'] ?? null) || filled($horas['cierra'] ?? null)
            );
            if (! $tieneHoras) {
                unset($datos['horarios']);
            }
        }

        if (array_key_exists('destino_id', $datos)) {
            $datos['destino_id'] = (string) $datos['destino_id'];
        }

        if (array_key_exists('categorias', $datos)) {
            $datos['categorias'] = array_values(
                array_map(
                    static fn ($id): string => (string) $id,
                    $datos['categorias'] ?? []
                )
            );
        }

        if (array_key_exists('costo', $datos)) {
            $datos['costo'] = (string) $datos['costo'];
        }

        foreach (['latitud', 'longitud'] as $campo) {
            if (isset($datos[$campo])) {
                $datos[$campo] = (string) $datos[$campo];
            }
        }

        return $datos;
    }
}
