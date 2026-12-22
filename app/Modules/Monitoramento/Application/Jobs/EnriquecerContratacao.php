<?php

namespace App\Modules\Monitoramento\Application\Jobs;

use App\Modules\Classificacoes\Application\Jobs\ClassificarContratacao;
use App\Modules\Contratacoes\Models\Arquivo;
use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Contratacoes\Models\Item;
use App\Modules\Editais\Application\Jobs\LerEdital;
use App\Modules\Monitoramento\Domain\ChaveCompra;
use App\Modules\Monitoramento\Domain\FontePncp;
use App\Modules\Monitoramento\Domain\PncpIndisponivel;
use App\Modules\PerfisDeBusca\Application\AvaliarContratacao;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** Busca itens e arquivos da contratação candidata e segue para a classificação. */
final class EnriquecerContratacao implements ShouldQueue
{
    use Queueable;

    public int $timeout = 110;

    public function __construct(public readonly int $contratacaoId) {}

    /** Prazo em vez de contagem: esperar a pausa do PNCP não pode esgotar as tentativas da fila inteira. */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addDay();
    }

    public function handle(FontePncp $pncp, AvaliarContratacao $avaliar): void
    {
        $contratacao = Contratacao::with('orgao')->findOrFail($this->contratacaoId);
        $chave = new ChaveCompra($contratacao->orgao->cnpj, $contratacao->ano, $contratacao->sequencial);

        try {
            $itens = $pncp->itens($chave);
            $arquivos = $pncp->arquivos($chave);
        } catch (PncpIndisponivel $e) {
            if (! $this->job) {
                throw $e;
            }
            $this->release($e->espera($this->attempts()));

            return;
        }

        DB::transaction(function () use ($contratacao, $itens, $arquivos) {
            $antes = Arquivo::where('contratacao_id', $contratacao->id)->pluck('raw', 'sequencial');
            Item::upsert(array_map(fn (array $i) => [
                'contratacao_id' => $contratacao->id,
                'numero' => $i['numeroItem'],
                'descricao' => $i['descricao'] ?? '',
                'tipo' => $i['materialOuServico'] ?? null,
                'quantidade' => $i['quantidade'] ?? null,
                'unidade_medida' => $i['unidadeMedida'] ?? null,
                'valor_unitario_estimado' => $i['valorUnitarioEstimado'] ?? null,
                'valor_total' => $i['valorTotal'] ?? null,
                'beneficio' => $i['tipoBeneficioNome'] ?? null,
                'raw' => json_encode($i),
            ], $itens), ['contratacao_id', 'numero']);
            Arquivo::upsert(array_map(fn (array $a) => [
                'contratacao_id' => $contratacao->id,
                'sequencial' => $a['sequencialDocumento'],
                'titulo' => $a['titulo'] ?? 'Sem título',
                'tipo' => $a['tipoDocumentoNome'] ?? null,
                'url' => $a['url'] ?? $a['uri'],
                'raw' => json_encode($a),
            ], $arquivos), ['contratacao_id', 'sequencial']);
            // Arquivo substituído no PNCP precisa ser lido de novo.
            $trocados = array_filter($arquivos, fn (array $a) => isset($antes[$a['sequencialDocumento']]) && $antes[$a['sequencialDocumento']] != $a);
            Arquivo::where('contratacao_id', $contratacao->id)->whereIn('sequencial', array_column($trocados, 'sequencialDocumento'))->update(['leitura' => null]);
            $contratacao->update(['enriquecida_em' => now()]);
        });

        // A leitura do edital termina na classificação. Encerradas não valem o download.
        if ($contratacao->estaAberta() && $arquivos !== []) {
            $avaliar->executar($contratacao, alertar: false);
            LerEdital::dispatch($contratacao->id);
        } else {
            ClassificarContratacao::dispatch($contratacao->id);
        }
    }
}
