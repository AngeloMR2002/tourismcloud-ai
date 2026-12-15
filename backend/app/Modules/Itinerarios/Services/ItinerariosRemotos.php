<?php

namespace App\Modules\Itinerarios\Services;

use App\Services\ClienteItinerary;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ItinerariosRemotos
{
    private const RUTA = '/api/turista/itinerarios';

    public function __construct(private readonly ClienteItinerary $cliente, private readonly Request $request) {}

    public function listar(array $filtros): LengthAwarePaginator
    {
        return $this->paginar($this->cliente->enviar('GET', $this->ruta(self::RUTA, $filtros)));
    }

    public function detalle(string $id): VistaItinerario
    {
        return $this->convertir($this->cliente->enviar('GET', self::RUTA.'/'.$id)['data']);
    }

    public function crear(array $datos): void
    {
        $this->cliente->enviar('POST', self::RUTA, $datos);
    }

    public function eliminar(string $id): void
    {
        $this->cliente->enviar('DELETE', self::RUTA.'/'.$id);
    }

    /** Envía el plan a la agencia; el teléfono es opcional y queda guardado con el envío. */
    public function enviarAgencia(string $id, ?string $telefono): VistaItinerario
    {
        return $this->convertir($this->cliente->enviar('POST', self::RUTA.'/'.$id.'/envio', ['contacto_telefono' => $telefono])['data']);
    }

    public function retirarEnvio(string $id): void
    {
        $this->cliente->enviar('DELETE', self::RUTA.'/'.$id.'/envio');
    }

    public function guardarItem(string $id, ?string $item, array $datos): void
    {
        $ruta = self::RUTA.'/'.$id.'/items';
        $this->cliente->enviar($item === null ? 'POST' : 'PUT', $item === null ? $ruta : $ruta.'/'.$item, $datos);
    }

    public function eliminarItem(string $id, string $item): void
    {
        $this->cliente->enviar('DELETE', self::RUTA.'/'.$id.'/items/'.$item);
    }

    public function agenda(): array
    {
        $respuesta = $this->cliente->enviar('GET', $this->ruta(self::RUTA.'/agenda', ['page' => $this->request->query('page')]));

        return [
            'itinerarios' => $this->paginar($respuesta),
            'totalProgramados' => $respuesta['total_programados'],
            'presupuestoReferencial' => (float) $respuesta['presupuesto_referencial'],
            'resumenEstados' => collect($respuesta['resumen_estados']),
        ];
    }

    public function resumen(bool $administrador): array
    {
        $ruta = $administrador ? '/api/admin/itinerarios/resumen' : self::RUTA.'/resumen';
        $datos = $this->cliente->enviar('GET', $ruta)['data'];

        return [
            'totalItinerarios' => $datos['total_itinerarios'],
            'itinerariosRecientes' => collect($datos['itinerarios_recientes'])->map($this->convertir(...)),
        ];
    }

    public function opciones(string $destino): Collection
    {
        $atributos = $this->request->attributes;
        $clave = 'itinerary.opciones.'.$destino;
        if (! $atributos->has($clave)) {
            $datos = $this->cliente->enviar('GET', $this->ruta(self::RUTA.'/opciones', ['destino_id' => $destino]))['data'];
            $atributos->set($clave, collect($datos)->map($this->convertir(...)));
        }

        return $atributos->get($clave);
    }

    private function ruta(string $ruta, array $filtros): string
    {
        $query = http_build_query($filtros, '', '&', PHP_QUERY_RFC3986);

        return $query === '' ? $ruta : $ruta.'?'.$query;
    }

    private function paginar(array $respuesta): LengthAwarePaginator
    {
        $meta = $respuesta['meta'] ?? [];
        abort_unless(is_array($respuesta['data']) && isset($meta['total'], $meta['per_page'], $meta['current_page']), 502);

        return (new LengthAwarePaginator(
            collect($respuesta['data'])->map($this->convertir(...)),
            $meta['total'],
            $meta['per_page'],
            $meta['current_page'],
            ['path' => $this->request->url()],
        ))->withQueryString();
    }

    public function convertir(array $fila): VistaItinerario
    {
        $envio = is_array($fila['envio'] ?? null) ? $fila['envio'] : null;

        return new VistaItinerario(array_replace($fila, [
            'created_at' => isset($fila['created_at']) ? Carbon::parse($fila['created_at']) : null,
            // Las fechas del viaje son días calendario de Lima; se leen sin hora para no correrlas de día.
            'envio' => $envio === null ? null : new VistaItinerario(array_replace($envio, [
                'enviado_at' => isset($envio['enviado_at']) ? Carbon::parse($envio['enviado_at']) : null,
                'fecha_inicio' => isset($envio['fecha_inicio']) ? Carbon::createFromFormat('!Y-m-d', $envio['fecha_inicio']) : null,
                'fecha_fin' => isset($envio['fecha_fin']) ? Carbon::createFromFormat('!Y-m-d', $envio['fecha_fin']) : null,
                'atendido_at' => isset($envio['atendido_at']) ? Carbon::parse($envio['atendido_at']) : null,
            ])),
            'diasItinerario' => collect($fila['dias_itinerario'] ?? [])->map(fn (array $dia) => new VistaItinerario(array_replace($dia, [
                'fecha' => isset($dia['fecha']) ? Carbon::parse($dia['fecha']) : null,
                'items' => collect($dia['items'] ?? [])->map(fn (array $item) => new VistaItinerario($item)),
            ]))),
        ]));
    }
}
