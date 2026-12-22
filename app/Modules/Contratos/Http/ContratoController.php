<?php

namespace App\Modules\Contratos\Http;

use App\Modules\Classificacoes\Domain\Categoria;
use App\Modules\Contratos\Models\Contrato;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ContratoController
{
    public function index(Request $request): JsonResponse
    {
        $pagina = $this->filtrar($request)->with(['orgao:id,razao_social', 'fornecedor'])->latest('data_assinatura')->latest('id')->paginate(20);

        return response()->json([
            'data' => $pagina->getCollection()->map(fn (Contrato $c) => [
                ...$c->only(['id', 'objeto', 'categoria', 'uf', 'valor', 'numero_controle_pncp', 'numero_controle_compra']),
                'municipio' => $c->municipio_nome,
                'orgao' => $c->orgao->razao_social,
                'fornecedor' => ['nome' => $c->fornecedor->nome, 'documento' => $c->fornecedor->documentoPublico()],
                'data_assinatura' => $c->data_assinatura?->toDateString(),
                'vigencia_fim' => $c->vigencia_fim?->toDateString(),
            ]),
            'meta' => ['current_page' => $pagina->currentPage(), 'last_page' => $pagina->lastPage(), 'per_page' => $pagina->perPage(), 'total' => $pagina->total()],
        ]);
    }

    public function exportar(Request $request): StreamedResponse
    {
        $linhas = $this->filtrar($request)->with(['orgao:id,razao_social', 'fornecedor'])->latest('data_assinatura')->latest('id')->limit(Csv::MAXIMO)->get();

        return Csv::baixar('contratos.csv', ['Objeto', 'Categoria', 'Órgão', 'Município', 'UF', 'Fornecedor', 'Documento', 'Valor', 'Assinatura', 'Fim da vigência'],
            $linhas->map(fn (Contrato $c) => [
                $c->objeto, Categoria::tryFrom((string) $c->categoria)?->nome(), $c->orgao->razao_social, $c->municipio_nome, $c->uf,
                $c->fornecedor->nome, $c->fornecedor->documentoPublico(), $c->valor, $c->data_assinatura?->format('d/m/Y'), $c->vigencia_fim?->format('d/m/Y'),
            ])->all());
    }

    public function resumo(Request $request): JsonResponse
    {
        $percentil = fn (string $p) => "percentile_cont({$p}) within group (order by valor)";

        return response()->json(['data' => [
            'precos' => $this->filtrar($request)->toBase()->where('valor', '>', 0)->groupBy('categoria')->orderBy('categoria')
                ->selectRaw("categoria, count(*) as contratos, {$percentil('0.25')} as quartil_1, {$percentil('0.5')} as mediana, {$percentil('0.75')} as quartil_3")->get(),
            'fornecedores' => $this->filtrar($request)->toBase()->join('fornecedores', 'fornecedores.id', 'contratos.fornecedor_id')
                ->groupBy('fornecedores.id', 'fornecedores.nome')->orderByDesc('contratos')->orderByDesc('valor_total')->limit(10)
                ->select('fornecedores.nome', DB::raw('count(*) as contratos'), DB::raw('sum(contratos.valor)::float as valor_total'))->get(),
        ]]);
    }

    /** @return Builder<Contrato> */
    private function filtrar(Request $request): Builder
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'categoria' => ['nullable', Rule::enum(Categoria::class)],
            'uf' => ['nullable', 'string', 'size:2'],
            'page' => ['integer', 'min:1'],
        ]);
        $contem = fn (string $v) => '%'.addcslashes($v, '%_\\').'%';

        // shortcut: ILIKE sem índice, adotar tsvector se a tabela passar de ~200 mil contratos.
        return Contrato::query()
            ->when($f['categoria'] ?? null, fn ($q, $v) => $q->where('contratos.categoria', $v))
            ->when($f['uf'] ?? null, fn ($q, $v) => $q->where('contratos.uf', mb_strtoupper($v)))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->whereLike('contratos.objeto', $contem($v))
                ->orWhereHas('fornecedor', fn ($q) => $q->whereLike('nome', $contem($v)))));
    }
}
