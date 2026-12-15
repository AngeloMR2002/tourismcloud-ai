<?php

namespace Tests\Feature;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route as Rutas;
use Illuminate\Testing\TestResponse;
use Tests\ItineraryPostgresTestCase;

/**
 * Barrido de todas las rutas de la API. El personal de la empresa 1 no ve los datos de la empresa 2 (itinerarios
 * de sus destinos y preferencias de quienes solo planificaron con ella) y el turista 42 no ve los del turista 43.
 * Cada ruta debe estar barrida o declarada en EXCLUIDAS con su motivo.
 *
 * Datos — propios: preferencia 401 (turista 42), itinerario 101 de la empresa 1, día 201, ítem 301.
 * Ajenos: preferencia 801 (turista 43), itinerario 501 de la empresa 2, día 601, ítem 701; todo menciona «Huaraz».
 * El itinerario ajeno está enviado a su empresa: el calendario de la empresa 1 no debe verlo ni cambiarlo.
 */
class BarridoAislamientoPostgresTest extends ItineraryPostgresTestCase
{
    private const string MARCA_AJENA = 'Huaraz';

    private const array IDENTIDADES = [
        'api/admin/' => ['sub' => '7', 'rol' => 'administrador', 'org' => '1'],
        'api/empresa/' => ['sub' => '7', 'rol' => 'administrador', 'org' => '1'],
        'api/proveedor/' => ['sub' => '8', 'rol' => 'proveedor', 'org' => '1'],
        'api/turista/' => ['sub' => '42', 'rol' => 'turista', 'org' => null],
    ];

    private const array EXCLUIDAS = [];

    /** Id ajeno según el parámetro de la ruta. */
    private const array IDS_AJENOS = ['preferencias' => 801, 'itinerarios' => 501, 'itemId' => 701];

    private const array IDS_PROPIOS = ['preferencias' => 401, 'itinerarios' => 101, 'itemId' => 301];

    private const int INEXISTENTE = 999999;

    private const string FILTROS_HACIA_AJENOS = '?turista_id=43&organizacion_id=2&destino_id=2&itinerario_id=501&desde=2026-12-01&hasta=2026-12-31';

    protected function setUp(): void
    {
        parent::setUp();
        // El catálogo no reconoce ningún id (como hace la consulta interna): las escrituras que lo consultan no crean datos.
        Http::fake(['https://catalogo.test/*' => Http::response(['data' => ['data' => [], 'current_page' => 1, 'last_page' => 1, 'total' => 0]])]);

        foreach ([[42, 1, 1, 'Chimbote', 401, 101, 201, 301], [43, 2, 2, 'Huaraz', 801, 501, 601, 701]] as [$turista, $empresa, $destino, $nombre, $preferencia, $itinerario, $dia, $item]) {
            DB::table('preferencias_turista')->insert(['id' => $preferencia, 'turista_id' => $turista, 'presupuesto_max' => 500, 'dias_disponibles' => 2]);
            DB::table('itinerarios')->insert(['id' => $itinerario, 'turista_id' => $turista, 'organizacion_id' => $empresa, 'destino_id' => $destino,
                'preferencia_id' => $preferencia, 'nombre' => 'Viaje a '.$nombre, 'descripcion' => 'Ruta por '.$nombre, 'dias' => 1]);
            DB::table('itinerario_dias')->insert(['id' => $dia, 'itinerario_id' => $itinerario, 'numero_dia' => 1, 'fecha' => '2026-12-20']);
            DB::table('itinerario_items')->insert(['id' => $item, 'itinerario_dia_id' => $dia, 'entidad_tipo' => 'atractivo',
                'entidad_id' => $destino * 10 + 1, 'hora_inicio' => '09:00', 'hora_fin' => '10:00', 'orden' => 1]);
        }
        DB::table('itinerarios')->where('id', 501)->update(['estado' => 'confirmado', 'enviado_at' => now(),
            'fecha_inicio' => '2026-12-20', 'fecha_fin' => '2026-12-20', 'contacto_telefono' => '+51 999 111 222']);
        foreach (['preferencias_turista', 'itinerarios', 'itinerario_dias', 'itinerario_items'] as $tabla) {
            DB::statement("SELECT setval(pg_get_serial_sequence('{$tabla}', 'id'), 1000)");
        }
    }

    public function test_toda_ruta_esta_barrida_o_excluida_con_motivo(): void
    {
        $sinCubrir = array_values(array_filter(array_keys($this->rutasApi()),
            fn (string $clave): bool => ! isset(self::EXCLUIDAS[$clave]) && $this->identidad($this->rutasApi()[$clave]) === null));

        $this->assertSame([], $sinCubrir, 'Rutas sin barrer: añade su identidad en IDENTIDADES o declárala en EXCLUIDAS con un motivo.');
    }

    public function test_un_recurso_ajeno_responde_igual_que_uno_inexistente_y_no_cambia(): void
    {
        $barridas = 0;
        foreach ($this->rutasApi() as $ruta) {
            if (! str_contains($ruta->uri(), '{id}')) {
                continue;
            }
            $metodo = $ruta->methods()[0];
            $identidad = $this->identidad($ruta);

            foreach ($this->variantes($ruta) as [$uriAjena, $uriInexistente]) {
                $antes = $this->huellaDatos();
                $ajena = $this->enviar($metodo, $uriAjena, $this->cuerpo($metodo), $identidad);
                $inexistente = $this->enviar($metodo, $uriInexistente, $this->cuerpo($metodo), $identidad);

                $this->assertLessThan(500, $ajena->getStatusCode(), "{$metodo} {$uriAjena} falló con un error del servidor.");
                $this->assertSame($this->resumen($inexistente), $this->resumen($ajena), "{$metodo} {$uriAjena} distingue un recurso ajeno de uno inexistente.");
                $this->assertFalse($ajena->isSuccessful(), "{$metodo} {$uriAjena} aceptó un recurso ajeno.");
                $this->assertSinFuga($ajena, "{$metodo} {$uriAjena}");
                $this->assertSame($antes, $this->huellaDatos(), "{$metodo} {$uriAjena} modificó datos.");
                $barridas++;
            }
        }

        $this->assertGreaterThanOrEqual(8, $barridas);
    }

    public function test_los_listados_resumenes_y_escrituras_sin_id_no_revelan_datos_ajenos(): void
    {
        $barridas = 0;
        foreach ($this->rutasApi() as $ruta) {
            if (str_contains($ruta->uri(), '{id}')) {
                continue;
            }
            $metodo = $ruta->methods()[0];
            $uris = ['/'.$ruta->uri()];
            if ($metodo === 'GET') {
                $uris[] = '/'.$ruta->uri().self::FILTROS_HACIA_AJENOS;
            }

            foreach ($uris as $uri) {
                $antesAjenos = $this->huellaDatos(soloAjenos: true);
                $respuesta = $this->enviar($metodo, $uri, $this->cuerpoSinId($metodo), $this->identidad($ruta));

                $this->assertLessThan(500, $respuesta->getStatusCode(), "{$metodo} {$uri} falló con un error del servidor.");
                $this->assertSinFuga($respuesta, "{$metodo} {$uri}");
                $this->assertSame($antesAjenos, $this->huellaDatos(soloAjenos: true), "{$metodo} {$uri} modificó datos ajenos.");
                $barridas++;
            }
        }

        $this->assertGreaterThanOrEqual(15, $barridas);
    }

    /** @return array<string, Route> */
    private function rutasApi(): array
    {
        $rutas = [];
        foreach (Rutas::getRoutes() as $ruta) {
            if (str_starts_with($ruta->uri(), 'api/')) {
                $rutas[$ruta->methods()[0].' '.$ruta->uri()] = $ruta;
            }
        }
        ksort($rutas);

        return $rutas;
    }

    /** @return array<string, string|null>|null */
    private function identidad(Route $ruta): ?array
    {
        foreach (self::IDENTIDADES as $prefijo => $identidad) {
            if (str_starts_with($ruta->uri(), $prefijo)) {
                return $identidad;
            }
        }

        return null;
    }

    /** @return list<array{string, string}> */
    private function variantes(Route $ruta): array
    {
        $uri = '/'.$ruta->uri();
        $recurso = str_contains($uri, '/preferencias/') ? 'preferencias' : 'itinerarios';
        $reemplazar = fn (int $id, int $item): string => strtr($uri, ['{id}' => (string) $id, '{itemId}' => (string) $item]);

        $variantes = [[$reemplazar(self::IDS_AJENOS[$recurso], self::IDS_AJENOS['itemId']), $reemplazar(self::INEXISTENTE, self::INEXISTENTE)]];
        if (str_contains($uri, '{itemId}')) {
            // Itinerario propio con un ítem de otro turista.
            $variantes[] = [$reemplazar(self::IDS_PROPIOS[$recurso], self::IDS_AJENOS['itemId']), $reemplazar(self::IDS_PROPIOS[$recurso], self::INEXISTENTE)];
        }

        return $variantes;
    }

    /** Cuerpos válidos en forma: si faltara el filtro, la petición modificaría el recurso ajeno. */
    private function cuerpo(string $metodo): ?array
    {
        return match ($metodo) {
            'PATCH' => ['motivo' => 'Motivo de cancelación de prueba'],
            'PUT' => ['turista_id' => 42, 'presupuesto_max' => '100.00', 'dias_disponibles' => 1, 'hora_inicio' => '11:00', 'hora_fin' => '12:00'],
            'POST' => ['entidad_tipo' => 'atractivo', 'entidad_id' => 11, 'numero_dia' => 1, 'hora_inicio' => '11:00', 'hora_fin' => '12:00', 'contacto_telefono' => null],
            default => null,
        };
    }

    /** Las escrituras sin id intentan usar datos ajenos: la preferencia, el itinerario o el turista de otro. */
    private function cuerpoSinId(string $metodo): ?array
    {
        return in_array($metodo, ['POST', 'PUT'], true)
            ? ['turista_id' => 43, 'preferencia_id' => 801, 'itinerario_id' => 501, 'destino_id' => 2, 'nombre' => 'Intento', 'dias' => 1]
            : null;
    }

    /** @return array{int, mixed} */
    private function resumen(TestResponse $respuesta): array
    {
        return [$respuesta->getStatusCode(), json_decode((string) $respuesta->getContent(), true)];
    }

    private function assertSinFuga(TestResponse $respuesta, string $peticion): void
    {
        $contenido = (string) $respuesta->getContent();
        $this->assertStringNotContainsString(self::MARCA_AJENA, $contenido, "{$peticion} reveló datos ajenos.");

        $ajenos = [];
        $datos = json_decode($contenido, true);
        if (is_array($datos)) {
            $this->buscarIdsAjenos($datos, $ajenos);
        }
        $this->assertSame([], $ajenos, "{$peticion} reveló identificadores ajenos.");
    }

    /** @param  array<mixed>  $datos @param  list<string>  $ajenos */
    private function buscarIdsAjenos(array $datos, array &$ajenos): void
    {
        foreach ($datos as $clave => $valor) {
            if (is_array($valor)) {
                $this->buscarIdsAjenos($valor, $ajenos);
            } elseif (is_string($clave) && ($clave === 'id' || str_ends_with($clave, '_id')) && is_scalar($valor)
                && (in_array((int) $valor, [501, 601, 701, 801], true)
                    || ($clave === 'turista_id' && (int) $valor === 43)
                    || ($clave === 'organizacion_id' && (int) $valor === 2))) {
                $ajenos[] = "{$clave}={$valor}";
            }
        }
    }

    /** @return array<string, string|null> */
    private function huellaDatos(bool $soloAjenos = false): array
    {
        $consultas = $soloAjenos
            ? [
                'preferencias_turista' => 'SELECT * FROM preferencias_turista WHERE turista_id = 43',
                'itinerarios' => 'SELECT * FROM itinerarios WHERE turista_id = 43 OR organizacion_id = 2',
                'itinerario_dias' => 'SELECT * FROM itinerario_dias WHERE itinerario_id = 501',
                'itinerario_items' => 'SELECT * FROM itinerario_items WHERE itinerario_dia_id = 601',
            ]
            : array_combine(
                $tablas = ['preferencias_turista', 'preferencia_categoria', 'itinerarios', 'itinerario_dias', 'itinerario_items'],
                array_map(fn (string $tabla): string => "SELECT * FROM {$tabla}", $tablas),
            );

        return array_map(
            fn (string $consulta): ?string => DB::selectOne("SELECT md5(coalesce(string_agg(t::text, '|' ORDER BY t::text), '')) AS h FROM ({$consulta}) t")->h,
            $consultas,
        );
    }
}
