<?php

use App\Modules\Empresas\Http\AutenticacaoController;
use App\Modules\Monitoramento\Http\SaudeController;
use Illuminate\Support\Facades\Route;

Route::get('health', SaudeController::class);
Route::post('auth/login', [AutenticacaoController::class, 'login'])->middleware('throttle:login');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('auth/me', [AutenticacaoController::class, 'me']);
    Route::post('auth/logout', [AutenticacaoController::class, 'logout']);
});
