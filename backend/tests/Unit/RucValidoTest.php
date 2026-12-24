<?php

namespace Tests\Unit;

use App\Modules\Usuarios\Rules\RucValido;
use PHPUnit\Framework\TestCase;

class RucValidoTest extends TestCase
{
    public function test_acepta_rucs_con_digito_verificador_correcto(): void
    {
        foreach (['10282882979', '20600000005', '20600000013', '20600000021'] as $ruc) {
            $this->assertTrue(RucValido::esValido($ruc), $ruc);
        }
    }

    public function test_rechaza_digito_verificador_prefijo_o_longitud_incorrectos(): void
    {
        foreach (['10282882978', '30600000005', '2060000000', '206000000050', '2060000000A', ''] as $ruc) {
            $this->assertFalse(RucValido::esValido($ruc), $ruc);
        }
    }

    public function test_normaliza_espacios_y_guiones(): void
    {
        $this->assertSame('10282882979', RucValido::normalizar(' 10-2828 82979 '));
        $this->assertNull(RucValido::normalizar('  '));
        $this->assertSame(['x'], RucValido::normalizar(['x']));
    }
}
