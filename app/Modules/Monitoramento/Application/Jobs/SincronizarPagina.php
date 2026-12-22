<?php

namespace App\Modules\Monitoramento\Application\Jobs;

use App\Modules\Contratacoes\Application\GravarContratacao;
use App\Modules\Contratacoes\Application\RegistroInvalido;
use App\Modules\Contratacoes\Application\ResultadoGravacao;
use App\Modules\Contratos\Application\GravarContrato;
use App\Modules\Monitoramento\Domain\Consulta;
use App\Modules\Monitoramento\Domain\FontePncp;
use App\Modules\Monitoramento\Domain\PncpIndisponivel;
use App\Modules\Monitoramento\Domain\TipoSincronizacao;
use App\Modules\Monitoramento\Models\SyncLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Processa uma página e enfileira a seguinte. O ponto de retomada é sync_logs.proxima_pagina. */
final class SincronizarPagina implements ShouldQueue
{
    use Queueable;

    public int $tries = 12;

    public int $timeout = 110;

    public function __construct(public readonly int $syncLogId, public readonly int $pagina) {}

    public function handle(FontePncp $pncp, GravarContratacao $gravarContratacao, GravarContrato $gravarContrato): void
    {
        $log = SyncLog::findOrFail($this->syncLogId);
        if ($log->proxima_pagina !== $this->pagina || $log->status === SyncLog::CONCLUIDO) {
            return;
        }
        $log->update(['status' => SyncLog::EXECUTANDO, 'iniciado_em' => $log->iniciado_em ?? now()]);

        try {
            $resposta = $pncp->consultar(new Consulta($log->tipo, $log->data_ref, $log->modalidade_id ?: null, $this->pagina));
        } catch (PncpIndisponivel $e) {
            if (! $this->job || $this->attempts() >= $this->tries) {
                throw $e;
            }
            $log->update(['erro' => $e->getMessage()]);
            $this->release($this->espera($e));

            return;
        }

        $novos = $alterados = 0;
        $recusados = [];
        foreach ($resposta->registros as $registro) {
            try {
                $resultado = $log->tipo === TipoSincronizacao::Contrato
                    ? $gravarContrato->executar($registro)
                    : $gravarContratacao->executar($registro);
                $novos += (int) ($resultado === ResultadoGravacao::Nova);
                $alterados += (int) ($resultado === ResultadoGravacao::Alterada);
            } catch (RegistroInvalido $e) {
                report($e);
                $recusados[] = $e->getMessage();
            }
        }

        $ultima = $this->pagina >= $resposta->totalPaginas;
        $avancou = SyncLog::whereKey($log->id)->where('proxima_pagina', $this->pagina)->update([
            'proxima_pagina' => $this->pagina + 1,
            'total_paginas' => $resposta->totalPaginas,
            'registros' => $log->registros + count($resposta->registros),
            'novos' => $log->novos + $novos,
            'alterados' => $log->alterados + $alterados,
            'status' => $ultima ? SyncLog::CONCLUIDO : SyncLog::EXECUTANDO,
            'terminado_em' => $ultima ? now() : null,
            'erro' => $recusados ? 'Registros recusados: '.implode('; ', array_slice($recusados, 0, 5)) : null,
        ]);

        if ($avancou && ! $ultima) {
            self::dispatch($log->id, $this->pagina + 1)->onQueue($this->queue);
        }
    }

    public function failed(?Throwable $e): void
    {
        SyncLog::whereKey($this->syncLogId)->where('status', '!=', SyncLog::CONCLUIDO)->update([
            'status' => SyncLog::FALHOU,
            'erro' => mb_substr((string) $e?->getMessage(), 0, 1000),
            'terminado_em' => now(),
        ]);
    }

    private function espera(PncpIndisponivel $e): int
    {
        $exponencial = min(600, 5 * 2 ** $this->attempts());

        return max($e->esperarSegundos, $exponencial) + random_int(0, 5);
    }
}
