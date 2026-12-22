<?php

namespace App\Modules\Classificacoes\Application\Jobs;

use App\Modules\Classificacoes\Application\Triagem;
use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Monitoramento\Application\Jobs\EnriquecerContratacao;
use App\Modules\PerfisDeBusca\Application\RecalcularScores;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Reaplica as regras de palavras-chave ao que já foi baixado, em lotes. */
final class RefazerTriagem implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    private const int LOTE = 2000;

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

    public function handle(Triagem $triagem): void
    {
        $lote = Contratacao::where('id', '>', $this->aPartirDe)->orderBy('id')->limit(self::LOTE)
            ->get(['id', 'objeto', 'informacao_complementar', 'candidata', 'triagem_categoria', 'triagem_termos', 'enriquecida_em']);
        foreach ($lote as $c) {
            $r = $triagem->avaliar(trim("{$c->objeto} {$c->informacao_complementar}"));
            $c->update(['candidata' => $r->candidata, 'triagem_categoria' => $r->categoria->value, 'triagem_termos' => $r->termos]);
            if ($r->candidata && ! $c->enriquecida_em) {
                EnriquecerContratacao::dispatch($c->id);
            }
        }
        if ($lote->count() === self::LOTE) {
            self::dispatch($lote->last()->id);
        } else {
            RecalcularScores::dispatch();
        }
    }
}
