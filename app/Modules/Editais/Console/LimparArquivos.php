<?php

namespace App\Modules\Editais\Console;

use App\Modules\Contratacoes\Models\Arquivo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

final class LimparArquivos extends Command
{
    protected $signature = 'radar:limpar-arquivos';

    protected $description = 'Apaga a cópia dos arquivos de licitações encerradas há muito tempo e sem participação. O texto lido permanece';

    public function handle(): int
    {
        $total = 0;
        Arquivo::whereNotNull('caminho')
            ->whereHas('contratacao', fn ($q) => $q->where('data_encerramento', '<', now()->subDays(config('radar.editais.dias_guardar')))->doesntHave('participacoes'))
            ->eachById(function (Arquivo $a) use (&$total) {
                Storage::disk('local')->delete($a->caminho);
                $a->update(['caminho' => null]);
                $total++;
            });
        $this->info("{$total} arquivos apagados.");

        return self::SUCCESS;
    }
}
