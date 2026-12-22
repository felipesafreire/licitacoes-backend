<?php

namespace App\Modules\Editais\Console;

use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Editais\Application\Jobs\LerEdital;
use Illuminate\Console\Command;

final class LerPendentes extends Command
{
    protected $signature = 'radar:ler-editais {--limite=100} {--refazer : Reaplica as regras também ao que já foi lido, sem baixar de novo}';

    protected $description = 'Enfileira a leitura dos editais abertos que ainda não foram lidos, começando pelos que fecham antes';

    public function handle(): int
    {
        $ids = Contratacao::abertas()->where('candidata', true)->has('arquivos')->unless($this->option('refazer'), fn ($q) => $q->doesntHave('leitura'))
            ->orderBy('data_encerramento')->limit((int) $this->option('limite'))->pluck('id');
        $ids->each(fn (int $id) => LerEdital::dispatch($id));
        $this->info("{$ids->count()} editais enfileirados.");

        return self::SUCCESS;
    }
}
