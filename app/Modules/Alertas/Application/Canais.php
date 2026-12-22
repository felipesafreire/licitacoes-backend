<?php

namespace App\Modules\Alertas\Application;

use App\Modules\Alertas\Domain\CanalDeAlerta;
use App\Modules\Alertas\Infrastructure\CanalEmail;
use App\Modules\Alertas\Infrastructure\CanalTelegram;
use App\Modules\Alertas\Models\ConfiguracaoNotificacao;

final class Canais
{
    /** @var array<string, CanalDeAlerta> */
    private array $canais;

    public function __construct(CanalEmail $email, CanalTelegram $telegram)
    {
        $this->canais = ['email' => $email, 'telegram' => $telegram];
    }

    public function obter(string $nome): CanalDeAlerta
    {
        return $this->canais[$nome];
    }

    /** @return list<string> */
    public function ativos(ConfiguracaoNotificacao $config): array
    {
        return array_keys(array_filter($this->canais, fn (CanalDeAlerta $c) => $c->ativo($config)));
    }
}
