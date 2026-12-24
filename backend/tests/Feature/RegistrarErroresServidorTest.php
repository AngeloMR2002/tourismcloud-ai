<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RegistrarErroresServidorTest extends TestCase
{
    public function test_registra_las_respuestas_5xx_sin_la_query_string(): void
    {
        Route::get('/prueba-error', fn () => abort(503));
        Log::spy();

        $this->get('/prueba-error?correo=persona@example.test')->assertServiceUnavailable();

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $mensaje, array $contexto): bool => $mensaje === 'Respuesta con error del servidor.'
            && $contexto['metodo'] === 'GET' && $contexto['ruta'] === '/prueba-error' && $contexto['estado'] === 503
            && is_int($contexto['duracion_ms']) && ! str_contains(json_encode($contexto), 'persona@example.test'));
    }

    public function test_no_registra_errores_del_cliente(): void
    {
        Route::get('/prueba-error', fn () => abort(404));
        Log::spy();

        $this->get('/prueba-error')->assertNotFound();

        Log::shouldNotHaveReceived('warning');
    }
}
