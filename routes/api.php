<?php

use App\Modules\Alertas\Http\NotificacaoController;
use App\Modules\Assinaturas\Http\AssinaturaController;
use App\Modules\Assinaturas\Http\AvisoAsaasController;
use App\Modules\Assinaturas\Http\ComercialController;
use App\Modules\Classificacoes\Http\ConfiguracaoIaController;
use App\Modules\Classificacoes\Http\RegraController;
use App\Modules\Contratacoes\Http\ContratacaoController;
use App\Modules\Contratos\Http\ContratoController;
use App\Modules\Editais\Http\EditalController;
use App\Modules\Empresas\Http\AcessoEmDia;
use App\Modules\Empresas\Http\AcompanhamentoController;
use App\Modules\Empresas\Http\AnexoController;
use App\Modules\Empresas\Http\AtestadoController;
use App\Modules\Empresas\Http\AutenticacaoController;
use App\Modules\Empresas\Http\CadastroController;
use App\Modules\Empresas\Http\DadosPropostaController;
use App\Modules\Empresas\Http\EmpresaController;
use App\Modules\Empresas\Http\SenhaController;
use App\Modules\Empresas\Http\UsuarioAtivo;
use App\Modules\Empresas\Http\UsuarioController;
use App\Modules\Monitoramento\Http\DashboardController;
use App\Modules\Monitoramento\Http\SaudeController;
use App\Modules\Monitoramento\Http\SincronizacaoController;
use App\Modules\Participacoes\Http\DocumentoController;
use App\Modules\Participacoes\Http\ParticipacaoController;
use App\Modules\Participacoes\Http\PropostaController;
use App\Modules\PerfisDeBusca\Http\PerfilController;
use Illuminate\Support\Facades\Route;

Route::get('health', SaudeController::class);
Route::post('auth/login', [AutenticacaoController::class, 'login'])->middleware('throttle:login');
Route::get('cadastro', [CadastroController::class, 'show']);
Route::middleware('throttle:cadastro')->group(function () {
    Route::post('cadastro', [CadastroController::class, 'store']);
    Route::post('senha/esqueci', [SenhaController::class, 'esqueci']);
});
Route::middleware('throttle:confirmacao')->group(function () {
    Route::post('cadastro/confirmar', [CadastroController::class, 'confirmar']);
    Route::post('senha/redefinir', [SenhaController::class, 'redefinir']);
});
Route::post('webhooks/asaas', AvisoAsaasController::class);

Route::middleware(['auth:sanctum', UsuarioAtivo::class])->group(function () {
    Route::get('auth/me', [AutenticacaoController::class, 'me']);
    Route::post('auth/logout', [AutenticacaoController::class, 'logout']);

    Route::put('conta/senha', [UsuarioController::class, 'trocarSenha'])->middleware('throttle:5,1');
    Route::get('assinatura', [AssinaturaController::class, 'show']);
    Route::middleware(['can:administrar', 'throttle:10,1'])->group(function () {
        Route::post('assinatura', [AssinaturaController::class, 'store']);
        Route::delete('assinatura', [AssinaturaController::class, 'destroy']);
    });
});

Route::middleware(['auth:sanctum', UsuarioAtivo::class, AcessoEmDia::class])->group(function () {
    Route::get('dashboard', DashboardController::class);

    Route::get('contratacoes', [ContratacaoController::class, 'index']);
    Route::get('contratacoes/exportar', [ContratacaoController::class, 'exportar'])->middleware('throttle:10,1');
    Route::get('contratacoes/{id}', [ContratacaoController::class, 'show'])->whereNumber('id');
    Route::prefix('contratacoes/{contratacao}')->whereNumber('contratacao')->group(function () {
        Route::get('historico', [ContratacaoController::class, 'historico']);
        Route::post('reclassificar', [ContratacaoController::class, 'reclassificar'])->middleware('throttle:10,1');
        Route::post('ler-edital', [EditalController::class, 'ler'])->middleware('throttle:10,1');
        Route::get('participacao', [ParticipacaoController::class, 'show']);
        Route::put('participacao', [ParticipacaoController::class, 'salvar']);
        Route::delete('participacao', [ParticipacaoController::class, 'remover']);
        Route::post('participacao/itens', [ParticipacaoController::class, 'criarItem']);
        Route::get('participacao/proposta', [PropostaController::class, 'show']);
        Route::put('participacao/proposta', [PropostaController::class, 'update']);
        Route::middleware('throttle:20,1')->group(function () {
            Route::get('participacao/proposta/pdf', [PropostaController::class, 'pdf']);
            Route::get('participacao/proposta/pacote', [PropostaController::class, 'baixar']);
        });
        Route::put('interesse', [AcompanhamentoController::class, 'interesse']);
        Route::put('favorito', [AcompanhamentoController::class, 'favorito']);
        Route::get('anotacoes', [AcompanhamentoController::class, 'anotacoes']);
        Route::post('anotacoes', [AcompanhamentoController::class, 'anotar']);
    });
    Route::delete('anotacoes/{anotacao}', [AcompanhamentoController::class, 'apagarAnotacao']);
    Route::get('arquivos/{arquivo}/copia', [EditalController::class, 'baixar'])->middleware('throttle:30,1');
    Route::get('participacoes', [ParticipacaoController::class, 'index']);
    Route::put('checklist/{item}', [ParticipacaoController::class, 'atualizarItem']);
    Route::delete('checklist/{item}', [ParticipacaoController::class, 'removerItem']);
    Route::get('empresa/dados', [DadosPropostaController::class, 'show']);
    Route::get('documentos', [DocumentoController::class, 'index']);
    Route::get('{tipo}/{id}/arquivo', [AnexoController::class, 'baixar'])->whereIn('tipo', ['documentos', 'atestados'])->whereNumber('id')->middleware('throttle:30,1');

    Route::get('contratos', [ContratoController::class, 'index']);
    Route::get('contratos/exportar', [ContratoController::class, 'exportar'])->middleware('throttle:10,1');
    Route::get('contratos/resumo', [ContratoController::class, 'resumo']);
    Route::get('municipios', [PerfilController::class, 'municipios']);
    Route::get('perfil-busca', [PerfilController::class, 'show']);
    Route::get('atestados', [AtestadoController::class, 'index']);
    Route::get('sincronizacoes', [SincronizacaoController::class, 'index']);
    Route::get('configuracoes/notificacoes', [NotificacaoController::class, 'show']);

    Route::middleware('can:administrar')->group(function () {
        Route::put('perfil-busca', [PerfilController::class, 'update']);
        Route::put('empresa/dados', [DadosPropostaController::class, 'update']);
        Route::apiResource('atestados', AtestadoController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('documentos', DocumentoController::class)->only(['store', 'update', 'destroy']);
        Route::post('{tipo}/{id}/arquivo', [AnexoController::class, 'guardar'])->whereIn('tipo', ['documentos', 'atestados'])->whereNumber('id')->middleware('throttle:20,1');
        Route::delete('{tipo}/{id}/arquivo', [AnexoController::class, 'remover'])->whereIn('tipo', ['documentos', 'atestados'])->whereNumber('id');
        Route::apiResource('usuarios', UsuarioController::class)->only(['index', 'store', 'update']);
        Route::put('configuracoes/notificacoes', [NotificacaoController::class, 'update']);
        Route::post('configuracoes/notificacoes/testar', [NotificacaoController::class, 'testar'])->middleware('throttle:5,1');
    });

    Route::middleware('can:operar')->group(function () {
        Route::apiResource('empresas', EmpresaController::class)->only(['index', 'store', 'update']);
        Route::get('planos', [ComercialController::class, 'planos']);
        Route::post('planos', [ComercialController::class, 'criarPlano']);
        Route::put('planos/{plano}', [ComercialController::class, 'alterarPlano']);
        Route::get('configuracoes/comercial', [ComercialController::class, 'show']);
        Route::put('configuracoes/comercial', [ComercialController::class, 'update']);
        Route::post('sincronizacoes', [SincronizacaoController::class, 'store'])->middleware('throttle:5,1');
        Route::get('configuracoes/ia', [ConfiguracaoIaController::class, 'show']);
        Route::put('configuracoes/ia', [ConfiguracaoIaController::class, 'update']);
        Route::apiResource('configuracoes/regras', RegraController::class)->only(['index', 'store', 'update', 'destroy'])->parameters(['regras' => 'regra']);
    });
});
