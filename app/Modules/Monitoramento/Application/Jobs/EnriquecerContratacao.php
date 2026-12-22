<?php

namespace App\Modules\Monitoramento\Application\Jobs;

use App\Modules\Classificacoes\Application\Jobs\ClassificarContratacao;
use App\Modules\Contratacoes\Models\Arquivo;
use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Contratacoes\Models\Item;
use App\Modules\Monitoramento\Domain\ChaveCompra;
use App\Modules\Monitoramento\Domain\FontePncp;
use App\Modules\Monitoramento\Domain\PncpIndisponivel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** Busca itens e arquivos da contratação candidata e segue para a classificação. */
final class EnriquecerContratacao implements ShouldQueue
{
    use Queueable;

    public int $tries = 12;

    public int $timeout = 110;

    public function __construct(public readonly int $contratacaoId) {}

    public function handle(FontePncp $pncp): void
    {
        $contratacao = Contratacao::with('orgao')->findOrFail($this->contratacaoId);
        $chave = new ChaveCompra($contratacao->orgao->cnpj, $contratacao->ano, $contratacao->sequencial);

        try {
            $itens = $pncp->itens($chave);
            $arquivos = $pncp->arquivos($chave);
        } catch (PncpIndisponivel $e) {
            if (! $this->job || $this->attempts() >= $this->tries) {
                throw $e;
            }
            $this->release(max($e->esperarSegundos, min(600, 5 * 2 ** $this->attempts())) + random_int(0, 5));

            return;
        }

        DB::transaction(function () use ($contratacao, $itens, $arquivos) {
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
            $contratacao->update(['enriquecida_em' => now()]);
        });

        ClassificarContratacao::dispatch($contratacao->id);
    }
}
