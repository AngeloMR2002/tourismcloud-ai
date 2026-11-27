<?php

use App\Modules\Recomendaciones\Http\Controllers\RecomendacionController;
use Illuminate\Support\Facades\Route;

Route::post('/ia/recomendaciones', RecomendacionController::class)->middleware('identidad.firmada:turista');
