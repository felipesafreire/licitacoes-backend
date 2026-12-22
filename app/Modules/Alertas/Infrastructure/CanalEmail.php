<?php

namespace App\Modules\Alertas\Infrastructure;

use App\Modules\Alertas\Domain\CanalDeAlerta;
use App\Modules\Alertas\Domain\FalhaNoEnvio;
use App\Modules\Alertas\Domain\Mensagem;
use App\Modules\Alertas\Models\ConfiguracaoNotificacao;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final class CanalEmail implements CanalDeAlerta
{
    public function ativo(ConfiguracaoNotificacao $config): bool
    {
        return $config->email_ativo && $config->emails !== [];
    }

    public function enviar(ConfiguracaoNotificacao $config, Mensagem $mensagem): void
    {
        try {
            Mail::html($mensagem->html(), fn ($m) => $m->to($config->emails)->subject($mensagem->assunto));
        } catch (TransportExceptionInterface $e) {
            report($e);
            throw new FalhaNoEnvio('O servidor de e-mail recusou ou não respondeu.');
        }
    }
}
