<?php

namespace App\Modules\Alertas\Infrastructure;

use App\Modules\Alertas\Domain\CanalDeAlerta;
use App\Modules\Alertas\Domain\FalhaNoEnvio;
use App\Modules\Alertas\Domain\Mensagem;
use App\Modules\Alertas\Models\ConfiguracaoNotificacao;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class CanalTelegram implements CanalDeAlerta
{
    public function ativo(ConfiguracaoNotificacao $config): bool
    {
        return $config->telegram_ativo && filled($config->telegram_chat_id) && filled(config('radar.telegram.token'));
    }

    public function enviar(ConfiguracaoNotificacao $config, Mensagem $mensagem): void
    {
        try {
            $resposta = Http::timeout(20)->post('https://api.telegram.org/bot'.config('radar.telegram.token').'/sendMessage', [
                'chat_id' => $config->telegram_chat_id,
                'text' => mb_strimwidth($mensagem->texto(), 0, 4000, '…'),
                'link_preview_options' => ['is_disabled' => true],
            ]);
        } catch (ConnectionException) {
            // A mensagem original traz a URL com o token: não propagar nem registrar.
            throw new FalhaNoEnvio('Não foi possível conectar ao Telegram.');
        }
        if (! $resposta->json('ok')) {
            throw new FalhaNoEnvio("Telegram recusou o envio ({$resposta->status()}): ".mb_substr((string) $resposta->json('description'), 0, 200));
        }
    }
}
