<?php

namespace App\Modules\Alertas\Console;

use App\Modules\Alertas\Application\Canais;
use App\Modules\Alertas\Application\Jobs\EnviarAlerta;
use App\Modules\Alertas\Models\ConfiguracaoNotificacao;
use Illuminate\Console\Command;

final class ResumoDiario extends Command
{
    protected $signature = 'radar:resumo-diario';

    protected $description = 'Envia o resumo do dia, mesmo sem novidades';

    public function handle(Canais $canais): int
    {
        foreach (ConfiguracaoNotificacao::where('resumo_diario', true)->get() as $config) {
            foreach ($canais->ativos($config) as $canal) {
                EnviarAlerta::dispatch($config->empresa_id, $canal, 'resumo:'.today()->toDateString())->onQueue('alertas');
            }
        }

        return self::SUCCESS;
    }
}
