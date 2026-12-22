<?php

namespace App\Modules\PerfisDeBusca\Application;

use App\Modules\Contratacoes\Models\Contratacao;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Refaz as notas após mudança de perfil ou atestado, e uma vez por dia porque o prazo entra na conta. */
final class RecalcularScores implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $timeout = 110;

    public int $uniqueFor = 600;

    public function __construct(private readonly int $aPartirDe = 0)
    {
        // Só usa o banco e alguém espera o resultado na tela: não pode ficar atrás dos downloads do PNCP.
        $this->onQueue('alertas');
    }

    public function uniqueId(): string
    {
        return (string) $this->aPartirDe;
    }

    public function handle(AvaliarContratacao $avaliar): void
    {
        $lote = Contratacao::where('candidata', true)->where('id', '>', $this->aPartirDe)->orderBy('id')->limit(500)->get();
        $lote->each(fn (Contratacao $c) => $avaliar->executar($c, alertar: false));
        if ($lote->count() === 500) {
            self::dispatch($lote->last()->id);
        }
    }
}
