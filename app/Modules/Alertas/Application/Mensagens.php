<?php

namespace App\Modules\Alertas\Application;

use App\Modules\Alertas\Domain\Mensagem;
use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Participacoes\Domain\Etapa;
use App\Modules\Participacoes\Models\ChecklistItem;
use App\Modules\Participacoes\Models\DocumentoEmpresa;
use App\Modules\Participacoes\Models\Participacao;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

final class Mensagens
{
    /** Devolve null se a licitação encerrou ou deixou de combinar com o perfil enquanto o alerta esperava na fila. */
    public function oportunidade(int $contratacaoId, int $empresaId): ?Mensagem
    {
        $c = $this->compativeis($empresaId)->find($contratacaoId);
        if (! $c) {
            return null;
        }

        return new Mensagem("Nova oportunidade (nota {$c->getAttribute('score')})", 'O radar encontrou uma licitação compatível com o seu perfil.', [
            ['titulo' => 'Oportunidade', 'itens' => [$this->item($c)]],
        ]);
    }

    public function resumo(int $empresaId): Mensagem
    {
        $novas = $this->compativeis($empresaId)->where('contratacoes.created_at', '>=', now()->subDay())->limit(10)->get();
        $abertas = $this->compativeis($empresaId)->whereNotIn('contratacoes.id', $novas->modelKeys())->limit(10)->get();
        $abertura = $novas->isEmpty()
            ? 'Nada novo hoje.'.($abertas->isEmpty() ? ' Nenhuma oportunidade compatível está aberta.' : ' Estas continuam abertas.')
            : trans_choice('{1} Uma oportunidade nova desde ontem.|[2,*] :count oportunidades novas desde ontem.', $novas->count());

        return new Mensagem('Resumo do Radar de Licitações, '.now()->format('d/m/Y'), $abertura, array_values(array_filter([
            ['titulo' => 'Novas', 'itens' => array_values($novas->map($this->item(...))->all())],
            ['titulo' => 'Continuam abertas', 'itens' => array_values($abertas->map($this->item(...))->all())],
        ], fn (array $s) => $s['itens'] !== [])));
    }

    /** O que vence logo: propostas em preparo, itens com data e documentos da empresa. null quando não há nada. */
    public function lembretes(int $empresaId): ?Mensagem
    {
        $emPreparo = Participacao::with(['contratacao', 'itens' => fn ($q) => $q->where('concluido', false)])
            ->where('empresa_id', $empresaId)->where('etapa', Etapa::Preparando)->whereHas('contratacao', fn ($q) => $q->abertas())->get();
        $fechando = $emPreparo->filter(fn (Participacao $p) => $p->contratacao->data_encerramento?->lte(now()->addDays(7)))->sortBy('contratacao.data_encerramento');
        $itens = $emPreparo->flatMap(fn (Participacao $p) => $p->itens->each(fn (ChecklistItem $i) => $i->setRelation('participacao', $p)))
            ->filter(fn (ChecklistItem $i) => $i->prazo?->between(today()->subDays(3), today()->addDays(3)))->sortBy('prazo');
        $documentos = DocumentoEmpresa::where('empresa_id', $empresaId)->whereBetween('validade', [today()->subDays(3), today()->addDays(15)])->orderBy('validade')->get();

        $secoes = array_values(array_filter([
            ['titulo' => 'Propostas que fecham em até 7 dias', 'itens' => array_values($fechando->map(fn (Participacao $p) => [
                'titulo' => $this->resumido($p->contratacao),
                'detalhe' => 'até '.$p->contratacao->data_encerramento?->format('d/m H:i').' · '.trans_choice('{0} checklist completo|{1} 1 item pendente|[2,*] :count itens pendentes', $p->itens->count()),
                'link' => $this->link("licitacoes/{$p->contratacao_id}"),
            ])->all())],
            ['titulo' => 'Itens do checklist com data próxima', 'itens' => array_values($itens->map(fn (ChecklistItem $i) => [
                'titulo' => $i->descricao,
                'detalhe' => $i->prazo?->format('d/m').' · '.$this->resumido($i->participacao->contratacao),
                'link' => $this->link("licitacoes/{$i->participacao->contratacao_id}"),
            ])->all())],
            ['titulo' => 'Documentos da empresa', 'itens' => array_values($documentos->map(fn (DocumentoEmpresa $d) => [
                'titulo' => $d->nome(),
                'detalhe' => ($d->validade?->isBefore(today()) ? 'venceu em ' : 'vence em ').$d->validade?->format('d/m/Y'),
                'link' => $this->link('configuracoes?aba=documentos'),
            ])->all())],
        ], fn (array $s) => $s['itens'] !== []));

        return $secoes === [] ? null : new Mensagem('Prazos do Radar de Licitações, '.now()->format('d/m/Y'), 'Estes prazos estão chegando.', $secoes);
    }

    private function resumido(Contratacao $c): string
    {
        return Str::limit(Str::squish($c->objeto), 180);
    }

    private function link(string $caminho): string
    {
        return rtrim((string) config('app.url'), '/')."/{$caminho}";
    }

    /** @return Builder<Contratacao> */
    private function compativeis(int $empresaId): Builder
    {
        return Contratacao::abertas()
            ->join('avaliacoes', 'avaliacoes.contratacao_id', 'contratacoes.id')
            ->join('perfis_busca', 'perfis_busca.id', 'avaliacoes.perfil_busca_id')
            ->where('perfis_busca.empresa_id', $empresaId)
            ->where('contratacoes.candidata', true)
            ->where('avaliacoes.compativel', true)
            ->orderByDesc('avaliacoes.score')->orderBy('contratacoes.data_encerramento')
            ->select('contratacoes.*', 'avaliacoes.score');
    }

    /** @return array{titulo: string, detalhe: string, link: string} */
    private function item(Contratacao $c): array
    {
        return [
            'titulo' => $this->resumido($c),
            'detalhe' => implode(' · ', array_filter([
                "nota {$c->getAttribute('score')}",
                $c->municipio_nome ? "{$c->municipio_nome}/{$c->uf}" : null,
                $c->valor_estimado ? Number::currency($c->valor_estimado, 'BRL', 'pt_BR') : 'valor não informado',
                'até '.$c->data_encerramento?->format('d/m H:i'),
            ])),
            'link' => $this->link("licitacoes/{$c->id}"),
        ];
    }
}
