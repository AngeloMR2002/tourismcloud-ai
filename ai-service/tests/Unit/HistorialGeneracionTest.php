<?php

namespace Tests\Unit;

use App\Modules\GeneracionItinerarios\Services\HistorialGeneracion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HistorialGeneracionTest extends TestCase
{
    #[DataProvider('textos')]
    public function test_oculta_datos_personales_sin_tocar_las_fechas(string $texto, string $esperado): void
    {
        self::assertSame($esperado, HistorialGeneracion::protegerTexto($texto));
    }

    public static function textos(): array
    {
        return [
            'rango ISO con guion' => ['Caraz del 2027-04-10 - 2027-04-12', 'Caraz del 2027-04-10 - 2027-04-12'],
            'rango ISO con espacio' => ['2027-04-10 2027-04-12', '2027-04-10 2027-04-12'],
            'fechas con barras' => ['del 10/04/2027 al 12/04/2027', 'del 10/04/2027 al 12/04/2027'],
            'teléfono junto a una fecha' => ['2027-04-10, llama al 987 654 321', '2027-04-10, llama al [dato omitido]'],
            'teléfono internacional' => ['Llámame al +51 987 654 321', 'Llámame al [dato omitido]'],
            'correo' => ['Escríbeme a ana.prueba@example.com', 'Escríbeme a [dato omitido]'],
            'credencial' => ['token=abc123 el 2027-1-5', '[dato omitido] el 2027-1-5'],
            'presupuesto' => ['hasta S/ 1500 en 3 días', 'hasta S/ 1500 en 3 días'],
        ];
    }
}
