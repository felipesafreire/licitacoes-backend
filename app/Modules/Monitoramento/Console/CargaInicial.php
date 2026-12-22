<?php

namespace App\Modules\Monitoramento\Console;

use App\Modules\Monitoramento\Application\AgendarSincronizacao;
use App\Modules\Monitoramento\Domain\TipoSincronizacao;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

final class CargaInicial extends Command
{
    protected $signature = 'radar:carga-inicial {--desde= : AAAA-MM-DD; padrão RADAR_DATA_INICIAL}';

    protected $description = 'Agenda a varredura de publicações desde a data inicial, em prioridade baixa';

    public function handle(AgendarSincronizacao $agendar): int
    {
        $desde = CarbonImmutable::parse($this->option('desde') ?: config('radar.data_inicial'))->startOfDay();
        $total = 0;
        // Do dia mais recente para o mais antigo: o que ainda está aberto chega primeiro.
        for ($dia = CarbonImmutable::today(); $dia >= $desde; $dia = $dia->subDay()) {
            $total += $agendar->executar(TipoSincronizacao::Publicacao, $dia, 'carga');
        }
        $this->info("{$total} varreduras agendadas.");

        return self::SUCCESS;
    }
}
