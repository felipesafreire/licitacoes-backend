<?php

namespace App\Modules\Monitoramento\Application;

use App\Modules\Monitoramento\Application\Jobs\SincronizarPagina;
use App\Modules\Monitoramento\Domain\TipoSincronizacao;
use App\Modules\Monitoramento\Models\SyncLog;
use Carbon\CarbonInterface;

final class AgendarSincronizacao
{
    public function executar(TipoSincronizacao $tipo, CarbonInterface $data, string $fila = 'sync'): int
    {
        $criadas = 0;
        foreach ($tipo->exigeModalidade() ? config('radar.pncp.modalidades') : [0] as $modalidade) {
            $chave = ['tipo' => $tipo, 'data_ref' => $data->toDateString(), 'modalidade_id' => $modalidade];
            if (SyncLog::where($chave)->whereIn('status', [SyncLog::PENDENTE, SyncLog::EXECUTANDO])->exists()) {
                continue;
            }
            $log = SyncLog::create([...$chave, 'status' => SyncLog::PENDENTE]);
            SincronizarPagina::dispatch($log->id, 1)->onQueue($fila);
            $criadas++;
        }

        return $criadas;
    }
}
