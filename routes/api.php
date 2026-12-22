<?php

use App\Modules\Alertas\Http\NotificacaoController;
use App\Modules\Classificacoes\Http\ConfiguracaoIaController;
use App\Modules\Classificacoes\Http\RegraController;
use App\Modules\Contratacoes\Http\ContratacaoController;
use App\Modules\Contratos\Http\ContratoController;
use App\Modules\Empresas\Http\AcompanhamentoController;
use App\Modules\Empresas\Http\AtestadoController;
use App\Modules\Empresas\Http\AutenticacaoController;
use App\Modules\Monitoramento\Http\DashboardController;
use App\Modules\Monitoramento\Http\SaudeController;
use App\Modules\Monitoramento\Http\SincronizacaoController;
use App\Modules\PerfisDeBusca\Http\PerfilController;
use Illuminate\Support\Facades\Route;

Route::get('health', SaudeController::class);
Route::post('auth/login', [AutenticacaoController::class, 'login'])->middleware('throttle:login');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('auth/me', [AutenticacaoController::class, 'me']);
    Route::post('auth/logout', [AutenticacaoController::class, 'logout']);

    Route::get('dashboard', DashboardController::class);

    Route::get('contratacoes', [ContratacaoController::class, 'index']);
    Route::get('contratacoes/{id}', [ContratacaoController::class, 'show'])->whereNumber('id');
    Route::prefix('contratacoes/{contratacao}')->whereNumber('contratacao')->group(function () {
        Route::get('historico', [ContratacaoController::class, 'historico']);
        Route::post('reclassificar', [ContratacaoController::class, 'reclassificar'])->middleware('throttle:10,1');
        Route::put('interesse', [AcompanhamentoController::class, 'interesse']);
        Route::put('favorito', [AcompanhamentoController::class, 'favorito']);
        Route::get('anotacoes', [AcompanhamentoController::class, 'anotacoes']);
        Route::post('anotacoes', [AcompanhamentoController::class, 'anotar']);
    });
    Route::delete('anotacoes/{anotacao}', [AcompanhamentoController::class, 'apagarAnotacao']);

    Route::get('contratos', [ContratoController::class, 'index']);
    Route::get('contratos/resumo', [ContratoController::class, 'resumo']);
    Route::get('municipios', [PerfilController::class, 'municipios']);
    Route::get('perfil-busca', [PerfilController::class, 'show']);
    Route::get('atestados', [AtestadoController::class, 'index']);
    Route::get('sincronizacoes', [SincronizacaoController::class, 'index']);
    Route::get('configuracoes/notificacoes', [NotificacaoController::class, 'show']);
    Route::get('configuracoes/ia', [ConfiguracaoIaController::class, 'show']);
    Route::get('configuracoes/regras', [RegraController::class, 'index']);

    Route::middleware('can:administrar')->group(function () {
        Route::put('perfil-busca', [PerfilController::class, 'update']);
        Route::apiResource('atestados', AtestadoController::class)->only(['store', 'update', 'destroy']);
        Route::post('sincronizacoes', [SincronizacaoController::class, 'store'])->middleware('throttle:5,1');
        Route::put('configuracoes/notificacoes', [NotificacaoController::class, 'update']);
        Route::post('configuracoes/notificacoes/testar', [NotificacaoController::class, 'testar'])->middleware('throttle:5,1');
        Route::put('configuracoes/ia', [ConfiguracaoIaController::class, 'update']);
        Route::apiResource('configuracoes/regras', RegraController::class)->only(['store', 'update', 'destroy'])->parameters(['regras' => 'regra']);
    });
});
