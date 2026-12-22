<?php

namespace App\Modules\Participacoes\Http;

use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Empresas\Models\Interesse;
use App\Modules\Empresas\Models\User;
use App\Modules\Participacoes\Application\MontarChecklist;
use App\Modules\Participacoes\Domain\Etapa;
use App\Modules\Participacoes\Domain\TipoDocumento;
use App\Modules\Participacoes\Models\ChecklistItem;
use App\Modules\Participacoes\Models\DocumentoEmpresa;
use App\Modules\Participacoes\Models\Participacao;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class ParticipacaoController
{
    public function index(Request $request): JsonResponse
    {
        // shortcut: sem paginação; rever se uma empresa passar de algumas centenas de participações.
        $participacoes = Participacao::select('participacoes.*')->with(['contratacao.orgao', 'responsavel'])
            ->withCount(['itens', 'itens as pendentes_count' => fn ($q) => $q->where('concluido', false)])
            ->where('participacoes.empresa_id', $request->user()->empresa_id)
            ->join('contratacoes', 'contratacoes.id', 'participacoes.contratacao_id')
            ->orderByRaw('contratacoes.data_encerramento asc nulls last')->get();

        return response()->json(['data' => $participacoes->map(fn (Participacao $p) => $this->formatar($p) + [
            'itens_total' => (int) $p->getAttribute('itens_count'),
            'itens_pendentes' => (int) $p->getAttribute('pendentes_count'),
            'licitacao' => [
                'id' => $p->contratacao->id,
                'objeto' => $p->contratacao->objeto,
                'orgao' => $p->contratacao->orgao->razao_social,
                'municipio' => $p->contratacao->municipio_nome,
                'uf' => $p->contratacao->uf,
                'valor_estimado' => $p->contratacao->valor_estimado ?: null,
                'data_encerramento' => $p->contratacao->data_encerramento?->toIso8601String(),
                'aberta' => $p->contratacao->estaAberta(),
            ],
        ])]);
    }

    public function show(Request $request, Contratacao $contratacao): JsonResponse
    {
        $empresa = $request->user()->empresa_id;
        $participacao = Participacao::with(['itens', 'responsavel'])->where('empresa_id', $empresa)->where('contratacao_id', $contratacao->id)->first();
        $documentos = DocumentoEmpresa::where('empresa_id', $empresa)->where('tipo', '!=', TipoDocumento::Outro->value)
            ->orderByRaw('validade desc nulls first')->get()->unique(fn (DocumentoEmpresa $d) => $d->tipo->value)->keyBy(fn (DocumentoEmpresa $d) => $d->tipo->value);

        return response()->json(['data' => $participacao ? $this->formatar($participacao) + [
            'itens' => $participacao->itens->map(fn (ChecklistItem $i) => $this->item($i, $documentos, $contratacao)),
        ] : null, 'equipe' => User::where('empresa_id', $empresa)->where('ativo', true)->orderBy('name')->get(['id', 'name'])->map(fn (User $u) => ['id' => $u->id, 'nome' => $u->name])]);
    }

    public function salvar(Request $request, Contratacao $contratacao, MontarChecklist $checklist): JsonResponse
    {
        $empresa = $request->user()->empresa_id;
        $dados = $request->validate([
            'etapa' => ['required', Rule::enum(Etapa::class)],
            'valor_proposta' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'responsavel_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('empresa_id', $empresa)->where('ativo', true)],
            'observacao' => ['nullable', 'string', 'max:2000'],
        ]);
        DB::transaction(function () use ($dados, $empresa, $contratacao, $request, $checklist) {
            $participacao = Participacao::updateOrCreate(['empresa_id' => $empresa, 'contratacao_id' => $contratacao->id], $dados);
            if ($participacao->wasRecentlyCreated) {
                $checklist->criar($participacao);
                // Uma oportunidade descartada sumiria da lista mesmo com a proposta em preparo.
                Interesse::updateOrCreate(['empresa_id' => $empresa, 'contratacao_id' => $contratacao->id], ['status' => 'interessado', 'user_id' => $request->user()->id]);
            }
        });

        return $this->show($request, $contratacao);
    }

    public function remover(Request $request, Contratacao $contratacao): Response
    {
        Participacao::where('empresa_id', $request->user()->empresa_id)->where('contratacao_id', $contratacao->id)->delete();

        return response()->noContent();
    }

    public function criarItem(Request $request, Contratacao $contratacao): JsonResponse
    {
        $participacao = Participacao::where('empresa_id', $request->user()->empresa_id)->where('contratacao_id', $contratacao->id)->firstOrFail();
        $participacao->itens()->create($request->validate([
            'descricao' => ['required', 'string', 'max:255'],
            'prazo' => ['nullable', 'date_format:Y-m-d'],
        ]) + ['tipo' => TipoDocumento::Outro, 'origem' => 'manual']);

        return $this->show($request, $contratacao)->setStatusCode(201);
    }

    public function atualizarItem(Request $request, ChecklistItem $item): Response
    {
        $this->conferirDono($request, $item);
        $item->update($request->validate(['concluido' => ['boolean'], 'prazo' => ['nullable', 'date_format:Y-m-d']]));

        return response()->noContent();
    }

    public function removerItem(Request $request, ChecklistItem $item): Response
    {
        $this->conferirDono($request, $item);
        $item->delete();

        return response()->noContent();
    }

    private function conferirDono(Request $request, ChecklistItem $item): void
    {
        abort_unless($item->participacao->empresa_id === $request->user()->empresa_id, 404);
    }

    /** @return array<string, mixed> */
    private function formatar(Participacao $p): array
    {
        return [
            'id' => $p->id,
            'etapa' => $p->etapa->value,
            'valor_proposta' => $p->valor_proposta,
            'responsavel' => $p->responsavel ? ['id' => $p->responsavel->id, 'nome' => $p->responsavel->name] : null,
            'observacao' => $p->observacao,
            'atualizada_em' => $p->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @param  Collection<string, DocumentoEmpresa>  $documentos
     * @return array<string, mixed>
     */
    private function item(ChecklistItem $i, Collection $documentos, Contratacao $c): array
    {
        $documento = $documentos->get($i->tipo->value);

        return [
            ...$i->only(['id', 'descricao', 'origem', 'concluido', 'trecho', 'documento', 'pagina']),
            'tipo' => $i->tipo->value,
            'prazo' => $i->prazo?->toDateString(),
            // Só para tipos conhecidos dá para dizer se a empresa tem o documento.
            'na_empresa' => $i->tipo === TipoDocumento::Outro ? null : [
                'situacao' => $documento ? $documento->situacao($c->data_encerramento) : 'ausente',
                'validade' => $documento?->validade?->toDateString(),
                'documento_id' => $documento?->arquivo_caminho ? $documento->id : null,
            ],
        ];
    }
}
