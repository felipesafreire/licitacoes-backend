<?php

namespace App\Modules\Monitoramento\Console;

use App\Modules\Monitoramento\Application\Jobs\SincronizarPagina;
use App\Modules\Monitoramento\Models\SyncLog;
use Illuminate\Console\Command;

final class Retomar extends Command
{
    protected $signature = 'radar:retomar';

    protected $description = 'Retoma varreduras que falharam ou pararam, a partir da página pendente';

    public function handle(): int
    {
        $logs = SyncLog::where('status', SyncLog::FALHOU)
            ->orWhere(fn ($q) => $q->where('status', SyncLog::EXECUTANDO)->where('updated_at', '<', now()->subHours(2)))
            ->get();
        foreach ($logs as $log) {
            $log->update(['status' => SyncLog::PENDENTE, 'terminado_em' => null]);
            SincronizarPagina::dispatch($log->id, $log->proxima_pagina)->onQueue($log->data_ref->lt(today()->subDays(2)) ? 'carga' : 'sync');
        }
        $this->info("{$logs->count()} varreduras retomadas.");

        return self::SUCCESS;
    }
}
