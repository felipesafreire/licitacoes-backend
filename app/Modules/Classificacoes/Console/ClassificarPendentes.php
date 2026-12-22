<?php

namespace App\Modules\Classificacoes\Console;

use App\Modules\Classificacoes\Application\ControleDeOrcamento;
use App\Modules\Classificacoes\Application\Jobs\ClassificarContratacao;
use App\Modules\Contratacoes\Models\Contratacao;
use Illuminate\Console\Command;

final class ClassificarPendentes extends Command
{
    protected $signature = 'radar:classificar-pendentes {--limite=300}';

    protected $description = 'Enfileira candidatas que ainda não foram classificadas pela IA, começando pelas abertas';

    public function handle(ControleDeOrcamento $orcamento): int
    {
        if ($motivo = $orcamento->impedimento()) {
            $this->info("IA indisponível: {$motivo}.");

            return self::SUCCESS;
        }
        $ids = Contratacao::where('candidata', true)->whereNotNull('enriquecida_em')->whereDoesntHave('classificacao')
            // Aberta e com arquivos passa antes pela leitura do edital, que chama a classificação.
            ->where(fn ($q) => $q->has('leitura')->orDoesntHave('arquivos')->orWhere('situacao_id', '!=', Contratacao::DIVULGADA)->orWhereNull('data_encerramento')->orWhere('data_encerramento', '<=', now()))
            ->orderByRaw('(situacao_id = 1 and data_encerramento > now()) desc nulls last')->latest('data_publicacao')
            ->limit((int) $this->option('limite'))->pluck('id');
        $ids->each(fn (int $id) => ClassificarContratacao::dispatch($id));
        $this->info("{$ids->count()} contratações enfileiradas.");

        return self::SUCCESS;
    }
}
