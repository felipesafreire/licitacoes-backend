<?php

namespace App\Modules\Alertas\Application;

use App\Modules\Alertas\Domain\Mensagem;
use App\Modules\Contratacoes\Models\Contratacao;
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
            'titulo' => Str::limit(Str::squish($c->objeto), 180),
            'detalhe' => implode(' · ', array_filter([
                "nota {$c->getAttribute('score')}",
                $c->municipio_nome ? "{$c->municipio_nome}/{$c->uf}" : null,
                $c->valor_estimado ? Number::currency($c->valor_estimado, 'BRL', 'pt_BR') : 'valor não informado',
                'até '.$c->data_encerramento?->format('d/m H:i'),
            ])),
            'link' => rtrim((string) config('app.url'), '/')."/licitacoes/{$c->id}",
        ];
    }
}
