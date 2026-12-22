<?php

namespace App\Modules\Alertas\Http;

use App\Modules\Alertas\Application\Canais;
use App\Modules\Alertas\Domain\FalhaNoEnvio;
use App\Modules\Alertas\Domain\Mensagem;
use App\Modules\Alertas\Models\ConfiguracaoNotificacao;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class NotificacaoController
{
    private const array CAMPOS = ['email_ativo', 'emails', 'telegram_ativo', 'telegram_chat_id', 'alerta_imediato', 'resumo_diario'];

    public function show(Request $request): JsonResponse
    {
        return $this->responder(ConfiguracaoNotificacao::daEmpresa($request->user()->empresa_id));
    }

    public function update(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'email_ativo' => ['required', 'boolean'],
            'emails' => ['present', 'array', 'max:10', 'required_if_accepted:email_ativo'],
            'emails.*' => ['email', 'distinct', 'max:255'],
            'telegram_ativo' => ['required', 'boolean'],
            'telegram_chat_id' => ['nullable', 'required_if_accepted:telegram_ativo', 'string', 'regex:/^(-?\d{1,20}|@\w{5,32})$/'],
            'alerta_imediato' => ['required', 'boolean'],
            'resumo_diario' => ['required', 'boolean'],
        ]);
        $config = ConfiguracaoNotificacao::daEmpresa($request->user()->empresa_id);
        $config->update($dados);

        return $this->responder($config);
    }

    public function testar(Request $request, Canais $canais): JsonResponse
    {
        $config = ConfiguracaoNotificacao::daEmpresa($request->user()->empresa_id);
        $resultado = [];
        foreach ($canais->ativos($config) as $nome) {
            try {
                $canais->obter($nome)->enviar($config, new Mensagem('Teste do Radar de Licitações', 'Este canal está pronto para receber alertas.'));
                $resultado[$nome] = ['ok' => true, 'erro' => null];
            } catch (FalhaNoEnvio $e) {
                $resultado[$nome] = ['ok' => false, 'erro' => $e->getMessage()];
            }
        }

        return response()->json(['data' => (object) $resultado]);
    }

    private function responder(ConfiguracaoNotificacao $c): JsonResponse
    {
        return response()->json(['data' => $c->only(self::CAMPOS) + ['telegram_configurado' => filled(config('radar.telegram.token'))]]);
    }
}
