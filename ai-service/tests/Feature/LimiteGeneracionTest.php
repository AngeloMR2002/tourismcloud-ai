<?php

namespace Tests\Feature;

use Tests\TestCase;

class LimiteGeneracionTest extends TestCase
{
    private const RUTA = '/api/ia/itinerarios/generar';

    public function test_limita_las_generaciones_por_usuario_y_no_afecta_a_otros(): void
    {
        config(['ia.generaciones_por_minuto' => 6, 'ia.generaciones_por_hora' => 40]);

        // Un cuerpo incompleto se rechaza en la validación, sin llamar al catálogo ni al LLM,
        // pero cuenta igualmente para el límite.
        for ($i = 0; $i < 6; $i++) {
            $this->enviarFirmado('POST', self::RUTA, ['indicaciones' => ''])->assertUnprocessable();
        }

        $this->enviarFirmado('POST', self::RUTA, ['indicaciones' => ''])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
        $this->enviarFirmado('POST', self::RUTA, ['indicaciones' => ''], ['sub' => '43'])->assertUnprocessable();
    }
}
