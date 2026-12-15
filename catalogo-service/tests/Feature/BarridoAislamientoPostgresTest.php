<?php

namespace Tests\Feature;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as Rutas;
use Illuminate\Testing\TestResponse;
use Tests\AislamientoPostgresTestCase;

/**
 * Barrido de todas las rutas de la API como la empresa 1 contra los datos de la empresa 2. Cada ruta debe estar
 * barrida o declarada en EXCLUIDAS con su motivo: una ruta nueva sin cubrir hace fallar
 * test_toda_ruta_esta_barrida_o_excluida_con_motivo.
 *
 * - Con identificador: la respuesta con un id de la empresa 2 es idéntica a la de un id inexistente.
 * - Sin identificador: ni la respuesta ni los filtros que apuntan a la empresa 2 revelan sus datos.
 * - En todos los casos: los datos no cambian y no hay errores 5xx.
 */
class BarridoAislamientoPostgresTest extends AislamientoPostgresTestCase
{
    /** Identidad de la empresa 1 con la que se recorre cada área protegida. */
    private const array IDENTIDADES = [
        'api/operador/' => ['sub' => '42', 'rol' => 'operador_turistico', 'org' => '1'],
        'api/proveedor/' => ['sub' => '43', 'rol' => 'proveedor', 'org' => '1'],
        'api/admin/' => ['sub' => '7', 'rol' => 'administrador', 'org' => '1'],
        'api/moderacion/' => ['sub' => '7', 'rol' => 'administrador', 'org' => '1', 'accion' => 'valoraciones.eliminar_terceros'],
        'api/consulta-catalogo/' => ['sub' => '42', 'rol' => 'operador_turistico', 'org' => '1'],
    ];

    /** Rutas que no recorre el barrido, con el motivo. */
    private const array EXCLUIDAS = [
        'GET api/catalogo/estado' => 'Estado del servicio: no devuelve datos de ninguna empresa.',
        'GET api/usuario/valoraciones/{tipo}/{recursoId}/mia' => 'Reseña propia del turista: se aísla por usuario (ValoracionesConsultasPostgresTest).',
        'PUT api/usuario/valoraciones/{tipo}/{recursoId}' => 'El turista reseña recursos de cualquier empresa; se aísla por usuario (ValoracionesEscrituraPostgresTest).',
        'DELETE api/usuario/valoraciones/{id}' => 'Solo borra la reseña propia del turista; se aísla por usuario (ValoracionesEscrituraPostgresTest).',
    ];

    /** Id de la empresa 2 según el recurso de la ruta. */
    private const array IDS_EMPRESA_B = [
        'destinos' => 2, 'atractivos' => 21, 'rutas' => 23, 'establecimientos' => 24, 'actividades' => 25, 'valoraciones' => 2,
    ];

    private const int INEXISTENTE = 999999;

    /** Filtros que apuntan a recursos de la empresa 2: un listado no debe usarlos para mostrarlos. */
    private const string FILTROS_HACIA_B = '?destino_id=2&ids[]=2&ids[]=21&ids[]=23&ids[]=24&ids[]=25&atractivo_id=21';

    public function test_toda_ruta_esta_barrida_o_excluida_con_motivo(): void
    {
        $sinCubrir = [];
        foreach ($this->rutasApi() as $clave => $ruta) {
            if (! isset(self::EXCLUIDAS[$clave]) && ! $this->esPublica($ruta) && $this->identidad($ruta) === null) {
                $sinCubrir[] = $clave;
            }
        }

        $this->assertSame([], $sinCubrir, 'Rutas sin barrer: añade su identidad en IDENTIDADES o declárala en EXCLUIDAS con un motivo.');
        $this->assertSame([], array_values(array_diff(array_keys(self::EXCLUIDAS), array_keys($this->rutasApi()))), 'EXCLUIDAS menciona rutas que ya no existen.');
    }

    public function test_las_rutas_protegidas_tratan_un_recurso_de_otra_empresa_como_inexistente(): void
    {
        $barridas = 0;
        foreach ($this->rutasApi() as $clave => $ruta) {
            $identidad = $this->identidad($ruta);
            if ($identidad === null || isset(self::EXCLUIDAS[$clave]) || ! $this->tieneIdentificador($ruta)) {
                continue;
            }
            $metodo = $ruta->methods()[0];

            foreach ($this->variantes($ruta) as [$uriAjena, $uriInexistente]) {
                $antes = $this->huellaDatos();
                $ajena = $this->enviar($metodo, $uriAjena, $this->cuerpo($metodo), $identidad);
                $inexistente = $this->enviar($metodo, $uriInexistente, $this->cuerpo($metodo), $identidad);

                $this->assertLessThan(500, $ajena->getStatusCode(), "{$metodo} {$uriAjena} falló con un error del servidor.");
                $this->assertSame($this->resumen($inexistente), $this->resumen($ajena), "{$metodo} {$uriAjena} distingue un recurso de otra empresa de uno inexistente.");
                $this->assertFalse($ajena->isSuccessful(), "{$metodo} {$uriAjena} aceptó un recurso de otra empresa.");
                $this->assertSinFuga($ajena, "{$metodo} {$uriAjena}");
                $this->assertSame($antes, $this->huellaDatos(), "{$metodo} {$uriAjena} modificó datos.");
                $barridas++;
            }
        }

        $this->assertGreaterThan(30, $barridas);
    }

    public function test_los_listados_y_opciones_protegidos_no_revelan_datos_de_otra_empresa(): void
    {
        $barridas = 0;
        foreach ($this->rutasApi() as $clave => $ruta) {
            $identidad = $this->identidad($ruta);
            if ($identidad === null || isset(self::EXCLUIDAS[$clave]) || $this->tieneIdentificador($ruta)) {
                continue;
            }
            $metodo = $ruta->methods()[0];

            foreach ($this->urisSinIdentificador($ruta) as $uri) {
                $antes = $this->huellaDatos();
                $respuesta = $this->enviar($metodo, $uri, $this->cuerpo($metodo), $identidad);

                $this->assertLessThan(500, $respuesta->getStatusCode(), "{$metodo} {$uri} falló con un error del servidor.");
                $this->assertSinFuga($respuesta, "{$metodo} {$uri}");
                $this->assertSame($antes, $this->huellaDatos(), "{$metodo} {$uri} modificó datos.");
                $barridas++;
            }
        }

        $this->assertGreaterThan(15, $barridas);
    }

    public function test_el_portal_publico_de_una_empresa_no_revela_la_otra(): void
    {
        $barridas = 0;
        foreach ($this->rutasApi() as $clave => $ruta) {
            if (! $this->esPublica($ruta) || isset(self::EXCLUIDAS[$clave])) {
                continue;
            }

            if ($this->tieneIdentificador($ruta)) {
                foreach ($this->variantes($ruta) as [$uriAjena, $uriInexistente]) {
                    $ajena = $this->getJson($uriAjena.'?organizacion_id=1');
                    $this->assertSame($this->resumen($this->getJson($uriInexistente.'?organizacion_id=1')), $this->resumen($ajena), "GET {$uriAjena} en el portal de la empresa 1.");
                    $this->assertSinFuga($ajena, "GET {$uriAjena}");
                    $barridas++;
                }

                continue;
            }

            foreach ($this->urisSinIdentificador($ruta) as $uri) {
                $respuesta = $this->getJson($uri.(str_contains($uri, '?') ? '&' : '?').'organizacion_id=1');
                $this->assertLessThan(500, $respuesta->getStatusCode(), "GET {$uri} falló con un error del servidor.");
                $this->assertSinFuga($respuesta, "GET {$uri} en el portal de la empresa 1");
                $barridas++;
            }
        }

        $this->assertGreaterThan(10, $barridas);
    }

    /** @return array<string, Route> Rutas de la API por «MÉTODO uri». */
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

    private function esPublica(Route $ruta): bool
    {
        return str_starts_with($ruta->uri(), 'api/catalogo/') && ! in_array('identidad.firmada', $ruta->gatherMiddleware(), true);
    }

    /** @return array<string, string>|null */
    private function identidad(Route $ruta): ?array
    {
        foreach (self::IDENTIDADES as $prefijo => $identidad) {
            if (str_starts_with($ruta->uri(), $prefijo)) {
                return $identidad;
            }
        }

        return null;
    }

    private function tieneIdentificador(Route $ruta): bool
    {
        return preg_match('/\{(id|recursoId|imagenId)\}/', $ruta->uri()) === 1;
    }

    /**
     * Pares (uri con datos de la empresa 2, uri con ids inexistentes). En las rutas con dos ids se prueba además
     * el recurso propio con un hijo ajeno (por ejemplo, una imagen de otra empresa).
     *
     * @return list<array{string, string}>
     */
    private function variantes(Route $ruta): array
    {
        $uri = '/'.$ruta->uri();
        $recurso = $this->recurso($uri);
        $ajeno = self::IDS_EMPRESA_B[$recurso] ?? self::IDS_EMPRESA_B['atractivos'];
        $propio = $ajeno === 2 ? 1 : $ajeno - 10;
        $reemplazar = fn (int|string $id, int|string $imagen): string => strtr($uri, [
            '{id}' => (string) $id, '{recursoId}' => (string) $id, '{imagenId}' => (string) $imagen,
            '{tipo}' => $recurso === 'valoraciones' ? 'atractivo' : 'portada',
        ]);

        $variantes = [[$reemplazar($ajeno, 2), $reemplazar(self::INEXISTENTE, self::INEXISTENTE)]];
        if (str_contains($uri, '{imagenId}')) {
            $variantes[] = [$reemplazar($propio, 2), $reemplazar($propio, self::INEXISTENTE)];
        }
        if (str_contains($uri, '{recursoId}')) {
            $variantes = [[$reemplazar(21, 0), $reemplazar(self::INEXISTENTE, 0)]];
        }

        return $variantes;
    }

    /** @return list<string> La ruta tal cual y con filtros que apuntan a la empresa 2 (solo lecturas). */
    private function urisSinIdentificador(Route $ruta): array
    {
        $uris = [];
        $tipos = $ruta->wheres['tipo'] ?? null;
        $valores = is_string($tipos) ? explode('|', trim($tipos, '()')) : [null];
        foreach ($valores as $tipo) {
            $uri = '/'.($tipo === null ? $ruta->uri() : str_replace('{tipo}', $tipo, $ruta->uri()));
            if (str_contains($uri, '{')) {
                $uri = strtr($uri, ['{tipo}' => 'portada']);
            }
            $uris[] = $uri;
            if (in_array('GET', $ruta->methods(), true)) {
                $uris[] = $uri.self::FILTROS_HACIA_B;
            }
        }

        return $uris;
    }

    private function recurso(string $uri): string
    {
        foreach (array_keys(self::IDS_EMPRESA_B) as $recurso) {
            if (str_contains($uri, '/'.$recurso)) {
                return $recurso;
            }
        }

        return 'atractivos';
    }

    /** Cuerpo plausible para las escrituras: si el filtro faltara, la petición modificaría el recurso ajeno. */
    private function cuerpo(string $metodo): ?array
    {
        return match ($metodo) {
            'PATCH', 'PUT' => ['nombre' => 'Cambiado por la empresa 1', 'estado' => 'inactivo'],
            'POST' => ['nombre' => 'Creado por la empresa 1'],
            default => null,
        };
    }

    /** @return array{int, mixed} Estado y cuerpo, para comparar dos respuestas. */
    private function resumen(TestResponse $respuesta): array
    {
        return [$respuesta->getStatusCode(), json_decode((string) $respuesta->getContent(), true)];
    }

    private function assertSinFuga(TestResponse $respuesta, string $peticion): void
    {
        $contenido = (string) $respuesta->getContent();
        $this->assertStringNotContainsString(self::MARCA_EMPRESA_B, $contenido, "{$peticion} reveló datos de la empresa 2.");

        $ajenos = [];
        $datos = json_decode($contenido, true);
        if (is_array($datos)) {
            $this->buscarIdsAjenos($datos, $ajenos);
        }
        $this->assertSame([], $ajenos, "{$peticion} reveló identificadores de la empresa 2.");
    }

    /** @param  array<mixed>  $datos @param  list<string>  $ajenos */
    private function buscarIdsAjenos(array $datos, array &$ajenos): void
    {
        foreach ($datos as $clave => $valor) {
            if (is_array($valor)) {
                $this->buscarIdsAjenos($valor, $ajenos);
            } elseif (is_string($clave) && ($clave === 'id' || str_ends_with($clave, '_id')) && is_scalar($valor)
                && (in_array((int) $valor, [21, 22, 23, 24, 25], true) || ($clave === 'organizacion_id' && (int) $valor === 2))) {
                $ajenos[] = "{$clave}={$valor}";
            }
        }
    }

    /** @return array<string, string|null> Huella del contenido de cada tabla del esquema de la prueba. */
    private function huellaDatos(): array
    {
        $tablas = DB::table('information_schema.tables')->where('table_schema', $this->esquema)
            ->where('table_type', 'BASE TABLE')->whereNotIn('table_name', ['migrations'])->orderBy('table_name')->pluck('table_name');
        $huella = [];
        foreach ($tablas as $tabla) {
            $huella[$tabla] = DB::selectOne("SELECT md5(coalesce(string_agg(t::text, '|' ORDER BY t::text), '')) AS h FROM \"{$tabla}\" t")->h;
        }

        return $huella;
    }
}
