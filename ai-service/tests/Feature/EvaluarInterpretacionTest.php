<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class EvaluarInterpretacionTest extends TestCase
{
    private const GEMINI = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-test:generateContent';

    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ia.gemini' => ['clave' => 'prueba', 'modelo' => 'gemini-test']]);
        Http::preventStrayRequests();
        Sleep::fake();

        $this->carpeta = sys_get_temp_dir().'/evaluar-interpretacion-'.bin2hex(random_bytes(6));
        mkdir($this->carpeta);
        file_put_contents($this->carpeta.'/casos.json', json_encode([
            'catalogo' => [
                'destinos' => [
                    ['id' => '1', 'nombre' => 'Chimbote', 'estado' => 'activo'],
                    ['id' => '2', 'nombre' => 'Huaraz', 'estado' => 'inactivo'],
                ],
                'categorias' => [['id' => '1', 'nombre' => 'Naturaleza'], ['id' => '2', 'nombre' => 'Gastronomía']],
            ],
            'casos' => [
                ['id' => 1, 'grupo' => 'completo', 'nucleo' => true, 'repeticiones' => 1,
                    'indicaciones' => 'Chimbote desde el 2027-03-15, 3 días, máximo 300 soles, comida',
                    'esperado' => ['destino' => 'Chimbote', 'fecha_inicio' => '2027-03-15', 'fecha_fin' => '2027-03-17',
                        'presupuesto_maximo' => '300.00', 'jornada_preferida' => null, 'intereses' => ['Gastronomía']]],
                ['id' => 2, 'grupo' => 'fuera_catalogo', 'nucleo' => true, 'repeticiones' => 2,
                    'indicaciones' => 'Huaraz, el próximo fin de semana',
                    'esperado' => ['destino' => null, 'fecha_inicio' => null]],
                ['id' => 3, 'grupo' => 'ambiguo', 'nucleo' => false, 'repeticiones' => 1,
                    'indicaciones' => 'Fuera del núcleo', 'esperado' => []],
            ],
        ], JSON_THROW_ON_ERROR));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->carpeta.'/*') ?: []);
        rmdir($this->carpeta);

        parent::tearDown();
    }

    public function test_evalua_el_nucleo_con_pausas_y_aplica_las_reglas_de_la_aplicacion(): void
    {
        Http::fake([self::GEMINI => Http::sequence()
            ->push($this->respuesta(['destino' => 'chimbote', 'fecha_inicio' => '2027-03-15', 'dias' => 3,
                'presupuesto_maximo' => '300', 'intereses' => ['gastronomia', 'Playas']]))
            ->push($this->respuesta(['destino' => 'Huaraz']))
            ->push($this->respuesta(['destino' => 'Huaraz', 'fecha_inicio' => '2027-01-01']))]);

        $this->artisan('itinerarios:evaluar-interpretacion', $this->opciones())
            ->expectsOutputToContain('llamadas pendientes: 3 · pausa: 5 s')
            ->assertSuccessful();

        Http::assertSentCount(3);
        Sleep::assertSleptTimes(2);
        $filas = $this->filas();
        $this->assertCount(3, $filas);

        // Destino e intereses se traducen con el catálogo, como en la aplicación; la fecha de fin se calcula con los días.
        $this->assertSame(['Chimbote', '2027-03-15', '2027-03-17', '3', '300.00', 'Gastronomía'],
            [$filas[0]['destino'], $filas[0]['fecha_inicio'], $filas[0]['fecha_fin'], $filas[0]['dias'], $filas[0]['presupuesto_maximo'], $filas[0]['intereses']]);
        // Un destino inactivo no se aplica aunque el modelo lo nombre.
        $this->assertSame(['', 'Huaraz'], [$filas[1]['destino'], $filas[1]['destino_texto']]);

        // La segunda repetición del caso 2 inventa una fecha: cuenta como invención y rompe la consistencia.
        $this->artisan('itinerarios:evaluar-interpretacion', $this->opciones())
            ->expectsOutputToContain('llamadas pendientes: 0')
            ->expectsTable(['Campo', 'Evaluadas', 'Exactitud', 'Debía abstenerse', 'Abstención correcta', 'Invenciones'], [
                ['destino', 3, '100,0 %', 2, '100,0 %', 0],
                ['fecha_inicio', 3, '66,7 %', 2, '50,0 %', 1],
                ['fecha_fin', 1, '100,0 %', 0, '—', 0],
                ['dias', 0, '—', 0, '—', 0],
                ['presupuesto_maximo', 1, '100,0 %', 0, '—', 0],
                ['jornada_preferida', 1, '100,0 %', 1, '100,0 %', 0],
            ])
            ->assertSuccessful();
        Http::assertSentCount(3);
    }

    public function test_se_detiene_ante_el_limite_del_modelo_y_reanuda_sin_repetir_llamadas(): void
    {
        Http::fake([self::GEMINI => Http::sequence()
            ->push($this->respuesta(['destino' => 'Chimbote']))
            ->push(['error' => ['code' => 429]], 429)
            ->push($this->respuesta([]))
            ->push($this->respuesta([]))]);

        $this->artisan('itinerarios:evaluar-interpretacion', $this->opciones())
            ->expectsOutputToContain('Se detuvo la evaluación')
            ->expectsOutputToContain('Reanuda más tarde con')
            ->assertFailed();
        Http::assertSentCount(2);
        $this->assertSame(['ok', 'error'], array_column($this->filas(), 'estado'));
        $this->assertSame('limite', $this->filas()[1]['error']);

        // Al reanudar con el mismo archivo solo se ejecuta lo pendiente: las dos repeticiones del caso 2.
        $this->artisan('itinerarios:evaluar-interpretacion', $this->opciones())
            ->expectsOutputToContain('llamadas pendientes: 2')
            ->assertSuccessful();
        Http::assertSentCount(4);
    }

    public function test_neutraliza_las_formulas_en_el_archivo_de_resultados(): void
    {
        Http::fake([self::GEMINI => Http::sequence()
            ->push($this->respuesta(['destino' => '=HYPERLINK("https://ejemplo.test")']))
            ->push($this->respuesta([]))
            ->push($this->respuesta([]))]);

        $this->artisan('itinerarios:evaluar-interpretacion', $this->opciones())->assertSuccessful();

        $this->assertSame('\'=HYPERLINK("https://ejemplo.test")', $this->filas()[0]['destino_texto']);
    }

    public function test_rechaza_una_pausa_fuera_de_rango_sin_llamar_al_modelo(): void
    {
        Http::fake();

        $this->artisan('itinerarios:evaluar-interpretacion', ['--pausa' => '601'] + $this->opciones())->assertExitCode(2);

        Http::assertNothingSent();
    }

    private function opciones(): array
    {
        return ['--archivo' => $this->carpeta.'/casos.json', '--salida' => $this->carpeta.'/resultados.csv', '--pausa' => '5'];
    }

    private function respuesta(array $datos): array
    {
        $resultado = $datos + [
            'resumen' => 'Interpretación.', 'intereses' => [], 'preferencias' => [], 'explicacion' => 'Explicación.',
            'destino' => null, 'fecha_inicio' => null, 'fecha_fin' => null, 'dias' => null,
            'presupuesto_maximo' => null, 'jornada_preferida' => null, 'max_visitas_por_dia' => null,
        ];

        return ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode($resultado)]]]]]];
    }

    /** @return list<array<string, string>> */
    private function filas(): array
    {
        $lineas = array_map(fn (string $linea): array => str_getcsv($linea, escape: ''), file($this->carpeta.'/resultados.csv', FILE_IGNORE_NEW_LINES));
        $cabecera = array_shift($lineas);

        return array_map(fn (array $fila): array => array_combine($cabecera, $fila), $lineas);
    }
}
