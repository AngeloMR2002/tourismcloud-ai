<?php

namespace Tests\Feature;

use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AtractivosEstablecimientosTest extends TestCase
{
    public function test_post_too_large_exception_muestra_vista_413_amigable(): void
    {
        Route::post('/test-post-too-large', function () {
            throw new PostTooLargeException;
        });

        $this->post('/test-post-too-large')
            ->assertStatus(413)
            ->assertSee('Los archivos son demasiado pesados');
    }
}
