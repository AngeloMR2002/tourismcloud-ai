<?php

use App\Modules\Usuarios\Http\Controllers\AuthController;
use App\Modules\Usuarios\Http\Controllers\ConfiguracionEmpresaController;
use App\Modules\Usuarios\Http\Controllers\EmpresaController;
use App\Modules\Usuarios\Http\Controllers\FavoritoController;
use App\Modules\Usuarios\Http\Controllers\PlanTuristaController;
use App\Modules\Usuarios\Http\Controllers\RegistroEmpresaController;
use App\Modules\Usuarios\Http\Controllers\UsuarioController;
use App\Modules\Usuarios\Http\Controllers\WebhookMercadoPagoController;
use Illuminate\Support\Facades\Route;

// Rutas para invitados (no logueados)
// Avisos de Mercado Pago sobre la suscripción del plan Pro: públicos y sin CSRF (bootstrap/app.php); se
// aceptan solo con la firma de la clave secreta del webhook.
Route::post('/webhooks/mercadopago', WebhookMercadoPagoController::class)->middleware('throttle:120,1')->name('webhooks.mercadopago');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');

    Route::get('/registro', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/registro', [AuthController::class, 'register'])->name('register.post');

    // Autenticación con Google
    Route::get('/auth/google', [AuthController::class, 'redirectToGoogle'])->name('auth.google');
    Route::get('/auth/google/callback', [AuthController::class, 'handleGoogleCallback'])->name('auth.google.callback');

    // Recuperación de contraseña con código al correo
    Route::get('/recuperar-password', [AuthController::class, 'showForgotForm'])->name('password.request');
    Route::post('/recuperar-password', [AuthController::class, 'sendResetCode'])->name('password.email');
    Route::get('/verificar-codigo', [AuthController::class, 'showVerifyCodeForm'])->name('password.verify');
    Route::post('/verificar-codigo', [AuthController::class, 'verifyCodeAndReset'])->name('password.update');

    // Registro de empresas por autoservicio (la plataforma revisa cada solicitud antes de activarla)
    Route::get('/registro-empresa', [RegistroEmpresaController::class, 'mostrar'])->name('empresa.registro');
    Route::post('/registro-empresa', [RegistroEmpresaController::class, 'registrar'])->middleware('throttle:10,60')->name('empresa.registro.post');
    Route::get('/registro-empresa/enviada', [RegistroEmpresaController::class, 'enviada'])->name('empresa.registro.enviada');
    Route::get('/registro-empresa/reenviar', [RegistroEmpresaController::class, 'formularioReenvio'])->name('empresa.registro.reenviar');
    Route::post('/registro-empresa/reenviar', [RegistroEmpresaController::class, 'reenviar'])->middleware('throttle:10,15')->name('empresa.registro.reenviar.post');
});

// Enlace del correo de confirmación: funciona con o sin sesión iniciada; la firma se valida en el controlador.
Route::get('/registro-empresa/verificar/{usuario}/{hash}', [RegistroEmpresaController::class, 'verificar'])
    ->whereNumber('usuario')->where('hash', '[0-9a-f]{40}')->middleware('throttle:20,1')->name('empresa.registro.verificar');

// Rutas para usuarios autenticados
Route::middleware('auth')->group(function () {
    Route::get('/favoritos', [FavoritoController::class, 'index'])->name('favoritos.index');
    Route::get('/favoritos/guardar/{tipo}/{id}', [FavoritoController::class, 'show'])->whereNumber('id')->name('favoritos.confirmar');
    Route::post('/favoritos/{tipo}/{id}', [FavoritoController::class, 'store'])->whereNumber('id')->name('favoritos.store');
    Route::delete('/favoritos/{tipo}/{id}', [FavoritoController::class, 'destroy'])->whereNumber('id')->name('favoritos.destroy');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});

// Gestión de usuarios: la plataforma ve a todos; cada empresa, solo a su personal (lo limita el controlador)
Route::middleware(['auth', 'role:administrador,administrador_plataforma'])->prefix('admin')->name('admin.')->group(function () {
    Route::patch('usuarios/{usuario}/estado', [UsuarioController::class, 'toggleEstado'])->name('usuarios.toggle-estado');

    Route::resource('usuarios', UsuarioController::class);
});

// Empresas de la plataforma: solo el administrador de la plataforma
Route::middleware(['auth', 'role:administrador_plataforma'])->prefix('plataforma')->name('plataforma.')->group(function () {
    Route::get('empresas', [EmpresaController::class, 'index'])->name('empresas.index');
    Route::get('empresas/crear', [EmpresaController::class, 'create'])->name('empresas.create');
    Route::post('empresas', [EmpresaController::class, 'store'])->name('empresas.store');
    Route::patch('empresas/{empresa}/estado', [EmpresaController::class, 'toggleEstado'])->whereNumber('empresa')->name('empresas.toggle-estado');
    Route::patch('empresas/{empresa}/aprobar', [EmpresaController::class, 'aprobar'])->whereNumber('empresa')->name('empresas.aprobar');
    Route::patch('empresas/{empresa}/rechazar', [EmpresaController::class, 'rechazar'])->whereNumber('empresa')->name('empresas.rechazar');
    Route::get('empresas/{empresa}/editar', [ConfiguracionEmpresaController::class, 'editar'])->whereNumber('empresa')->name('empresas.editar');
    Route::put('empresas/{empresa}', [ConfiguracionEmpresaController::class, 'actualizar'])->whereNumber('empresa')->name('empresas.actualizar');
});

// Configuración del portal de la propia empresa (nombre, logo, idioma, color y contacto)
Route::middleware(['auth', 'role:administrador'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('empresa', [ConfiguracionEmpresaController::class, 'editarPropia'])->name('empresa.editar');
    Route::put('empresa', [ConfiguracionEmpresaController::class, 'actualizarPropia'])->name('empresa.actualizar');
    Route::post('empresa/plan/suscripcion', [ConfiguracionEmpresaController::class, 'suscribir'])->middleware('throttle:10,60')->name('empresa.plan.suscribir');
    Route::delete('empresa/plan/suscripcion', [ConfiguracionEmpresaController::class, 'cancelarSuscripcion'])->middleware('throttle:10,60')->name('empresa.plan.cancelar');
});

// Plan del turista: itinerarios con IA por semana y suscripción al plan Pro con Mercado Pago.
Route::middleware(['auth', 'role:turista'])->prefix('mi-plan')->name('turista.plan.')->group(function () {
    Route::get('/', [PlanTuristaController::class, 'mostrar'])->name('mostrar');
    Route::post('suscripcion', [PlanTuristaController::class, 'suscribir'])->middleware('throttle:10,60')->name('suscribir');
    Route::delete('suscripcion', [PlanTuristaController::class, 'cancelar'])->middleware('throttle:10,60')->name('cancelar');
});
