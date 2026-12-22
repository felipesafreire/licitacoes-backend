<?php

namespace App\Modules\Alertas\Domain;

use App\Modules\Alertas\Models\ConfiguracaoNotificacao;

interface CanalDeAlerta
{
    public function ativo(ConfiguracaoNotificacao $config): bool;

    /** @throws FalhaNoEnvio com mensagem segura para guardar e exibir */
    public function enviar(ConfiguracaoNotificacao $config, Mensagem $mensagem): void;
}
