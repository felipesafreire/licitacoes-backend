<?php

namespace App\Modules\Alertas\Console;

use App\Modules\Alertas\Application\Canais;
use App\Modules\Alertas\Application\Jobs\EnviarAlerta;
use App\Modules\Alertas\Models\ConfiguracaoNotificacao;
use Illuminate\Console\Command;

final class Lembretes extends Command
{
    protected $signature = 'radar:lembretes';

    protected $description = 'Avisa sobre prazos de propostas, itens do checklist e documentos da empresa';

    public function handle(Canais $canais): int
    {
        foreach (ConfiguracaoNotificacao::ligadas('lembretes') as $config) {
            foreach ($canais->ativos($config) as $canal) {
                EnviarAlerta::dispatch($config->empresa_id, $canal, 'lembrete:'.today()->toDateString())->onQueue('alertas');
            }
        }

        return self::SUCCESS;
    }
}
