<?php

namespace App\Modules\Monitoramento\Console;

use App\Modules\Monitoramento\Application\AgendarSincronizacao;
use App\Modules\Monitoramento\Domain\TipoSincronizacao;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

final class Sincronizar extends Command
{
    protected $signature = 'radar:sincronizar {tipo : publicacao, atualizacao, proposta ou contrato} {--dias=1 : dias anteriores a incluir}';

    protected $description = 'Agenda uma varredura do PNCP';

    public function handle(AgendarSincronizacao $agendar): int
    {
        $tipo = TipoSincronizacao::from($this->argument('tipo'));
        if ($tipo === TipoSincronizacao::Proposta) {
            // Aqui a data é o limite do encerramento: cobre tudo que fecha nos próximos 60 dias.
            $agendar->executar($tipo, CarbonImmutable::today()->addDays(60));

            return self::SUCCESS;
        }
        foreach (range(0, max(0, (int) $this->option('dias'))) as $dias) {
            $agendar->executar($tipo, CarbonImmutable::today()->subDays($dias));
        }

        return self::SUCCESS;
    }
}
