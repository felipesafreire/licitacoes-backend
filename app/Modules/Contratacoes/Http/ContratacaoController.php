<?php

namespace App\Modules\Contratacoes\Http;

use App\Modules\Classificacoes\Application\ControleDeOrcamento;
use App\Modules\Classificacoes\Application\Jobs\ClassificarContratacao;
use App\Modules\Classificacoes\Domain\Categoria;
use App\Modules\Classificacoes\Models\Classificacao;
use App\Modules\Contratacoes\Application\BuscarContratacoes;
use App\Modules\Contratacoes\Application\ExigenciasDaLicitacao;
use App\Modules\Contratacoes\Models\Arquivo;
use App\Modules\Contratacoes\Models\Contratacao;
use App\Support\Csv;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ContratacaoController
{
    public function __construct(private readonly BuscarContratacoes $buscar) {}

    public function index(FiltroRequest $request): AnonymousResourceCollection
    {
        return ContratacaoResource::collection($this->buscar->executar($request->user()->empresa_id, $request->validated()));
    }

    /** Os mesmos filtros da lista. Para no limite de linhas do CSV. */
    public function exportar(FiltroRequest $request): StreamedResponse
    {
        $linhas = $this->buscar->filtrar($request->user()->empresa_id, $request->validated())->limit(Csv::MAXIMO)->get();

        return Csv::baixar('licitacoes.csv', ['Nota', 'Objeto', 'Órgão', 'Município', 'UF', 'Modalidade', 'Situação', 'Categoria', 'Valor estimado', 'Publicação', 'Encerramento', 'Link'],
            $linhas->map(fn (Contratacao $c) => [
                $c->getAttribute('score'), $c->objeto, $c->orgao->razao_social, $c->municipio_nome, $c->uf, $c->modalidade_nome, $c->situacao_nome,
                Categoria::tryFrom((string) $c->getAttribute('categoria'))?->nome(), $c->valor_estimado ?: null,
                $c->data_publicacao?->format('d/m/Y'), $c->data_encerramento?->format('d/m/Y H:i'), $c->linkPncp(),
            ])->all());
    }

    public function show(Request $request, int $id, ExigenciasDaLicitacao $exigencias): JsonResponse
    {
        $empresa = $request->user()->empresa_id;
        $resumo = $this->buscar->comResumo($this->buscar->base($empresa))->addSelect('avaliacoes.parcelas')->findOrFail($id);
        $c = Contratacao::with(['orgao', 'itens', 'arquivos.documentos:id,arquivo_id,nome,paginado,paginas_ocr,paginas_sem_texto', 'classificacao', 'leitura'])->findOrFail($id);
        $ia = $c->classificacao;

        return response()->json(['data' => [
            ...(new ContratacaoResource($resumo))->toArray($request),
            'orgao_cnpj' => $c->orgao->cnpj,
            'unidade' => $c->unidade_nome,
            'processo' => $c->processo,
            'informacao_complementar' => $c->informacao_complementar,
            'valor_homologado' => $c->valor_homologado,
            'registro_de_precos' => $c->srp,
            'data_abertura' => $c->data_abertura?->toIso8601String(),
            'link_pncp' => $c->linkPncp(),
            'link_origem' => $this->linkSeguro($c->link_origem),
            'score_parcelas' => json_decode((string) $resumo->getAttribute('parcelas'), true),
            'triagem' => ['categoria' => $c->triagem_categoria, 'termos' => $c->triagem_termos ?? []],
            'itens' => $c->itens->map->only(['numero', 'descricao', 'quantidade', 'unidade_medida', 'valor_unitario_estimado', 'valor_total', 'beneficio']),
            'arquivos' => $c->arquivos->map(fn (Arquivo $a) => [
                'id' => $a->id, 'titulo' => $a->titulo, 'tipo' => $a->tipo, 'url' => $this->linkSeguro($a->url),
                'leitura' => $a->leitura, 'leitura_erro' => $a->leitura_erro, 'copia' => $a->caminho !== null,
                'documentos' => $a->documentos->map->only(['nome', 'paginas_ocr', 'paginas_sem_texto']),
            ]),
            'portal_origem' => $c->raw['usuarioNome'] ?? null,
            'leitura' => $c->leitura ? ['status' => $c->leitura->status, 'lida_em' => $c->leitura->updated_at?->toIso8601String()] : null,
            'exigencias_detalhadas' => $exigencias->montar($c),
            'classificacao' => $ia ? [...$ia->only([
                'resumo', 'motivo_score', 'score_aderencia', 'complexidade_estimada', 'exige_atestado', 'atestado_detalhe', 'exige_prova_conceito',
                'exige_visita_presencial', 'exige_registro_especifico', 'registro_detalhe', 'beneficio_me_epp_local', 'cabe_me', 'modelo', 'versao_prompt',
            ]), 'evidencias' => (object) ($ia->evidencias ?? []), 'classificada_em' => $ia->created_at?->toIso8601String(),
                'resumo_edital' => $ia->analise['resumo_edital'] ?? null, 'requisitos_eliminatorios' => $ia->analise['requisitos_eliminatorios'] ?? []] : null,
        ]]);
    }

    public function historico(Contratacao $contratacao): JsonResponse
    {
        return response()->json(['data' => [
            'alteracoes' => $contratacao->alteracoes->map(fn ($a) => [
                'campo' => $a->campo, 'de' => $a->de, 'para' => $a->para, 'detectada_em' => $a->detectada_em->toIso8601String(),
            ]),
            'classificacoes' => Classificacao::where('contratacao_id', $contratacao->id)->latest('id')->get()->map(fn (Classificacao $c) => [
                ...$c->only(['status', 'categoria', 'score_aderencia', 'modelo', 'versao_prompt', 'erro', 'atual']), 'em' => $c->created_at?->toIso8601String(),
            ]),
        ]]);
    }

    public function reclassificar(Contratacao $contratacao, ControleDeOrcamento $orcamento): JsonResponse
    {
        if ($motivo = $orcamento->impedimento()) {
            return response()->json(['message' => 'A classificação por IA não está disponível agora.', 'motivo' => $motivo], 409);
        }
        ClassificarContratacao::dispatch($contratacao->id, true);

        return response()->json(['message' => 'Reclassificação iniciada.'], 202);
    }

    /** Os links vêm do PNCP: só http(s) chega ao navegador. */
    private function linkSeguro(?string $url): ?string
    {
        return $url && preg_match('#^https?://#i', $url) ? $url : null;
    }
}
