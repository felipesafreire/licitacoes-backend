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
    private const array CAMPOS = ['email_ativo', 'emails', 'alerta_imediato', 'resumo_diario', 'lembretes'];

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
            'alerta_imediato' => ['required', 'boolean'],
            'resumo_diario' => ['required', 'boolean'],
            'lembretes' => ['required', 'boolean'],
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
        return response()->json(['data' => $c->only(self::CAMPOS)]);
    }
}
