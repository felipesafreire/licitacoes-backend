<?php

namespace App\Modules\Contratacoes\Application;

use App\Modules\Classificacoes\Domain\Exigencia;
use App\Modules\Contratacoes\Models\Contratacao;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class BuscarContratacoes
{
    private const string CATEGORIA = 'coalesce(classificacoes.categoria, contratacoes.triagem_categoria)';

    private const array EXIGENCIAS = ['exige_atestado', 'exige_prova_conceito', 'exige_visita_presencial'];

    /** Colunas da listagem: sem o JSON bruto, que é grande e fica no banco. */
    private const array COLUNAS = [
        'id', 'numero_controle_pncp', 'orgao_id', 'ano', 'sequencial', 'uf', 'municipio_nome', 'modalidade_id', 'modalidade_nome',
        'situacao_id', 'situacao_nome', 'objeto', 'valor_estimado', 'data_publicacao', 'data_encerramento', 'triagem_categoria', 'candidata',
    ];

    /** Mesma precedência de Contratacao::exigencia(): IA conclusiva, depois a leitura do edital. */
    private static function exigencia(string $campo): string
    {
        $nada = Exigencia::NaoIdentificado->value;

        return "coalesce(nullif(classificacoes.{$campo}, '{$nada}'), leituras_edital.{$campo}, '{$nada}')";
    }

    /**
     * Contratações com a nota e o acompanhamento da empresa.
     *
     * @return Builder<Contratacao>
     */
    public function base(int $empresaId): Builder
    {
        return Contratacao::query()
            ->leftJoin('classificacoes', fn (JoinClause $j) => $j->on('classificacoes.contratacao_id', 'contratacoes.id')->where('classificacoes.atual', true))
            ->leftJoin('leituras_edital', 'leituras_edital.contratacao_id', 'contratacoes.id')
            ->leftJoin('perfis_busca', fn (JoinClause $j) => $j->where('perfis_busca.empresa_id', $empresaId))
            ->leftJoin('avaliacoes', fn (JoinClause $j) => $j->on('avaliacoes.contratacao_id', 'contratacoes.id')->on('avaliacoes.perfil_busca_id', 'perfis_busca.id'))
            ->leftJoin('interesses', fn (JoinClause $j) => $j->on('interesses.contratacao_id', 'contratacoes.id')->where('interesses.empresa_id', $empresaId))
            ->leftJoin('favoritos', fn (JoinClause $j) => $j->on('favoritos.contratacao_id', 'contratacoes.id')->where('favoritos.empresa_id', $empresaId));
    }

    /**
     * @param  Builder<Contratacao>  $query
     * @return Builder<Contratacao>
     */
    public function comResumo(Builder $query): Builder
    {
        return $query->with('orgao:id,cnpj,razao_social')
            ->select(array_map(fn (string $c) => "contratacoes.{$c}", self::COLUNAS))
            ->selectRaw(self::CATEGORIA.' as categoria')
            ->addSelect(['classificacoes.resumo', 'avaliacoes.score', 'avaliacoes.compativel', 'interesses.status as interesse', ...array_map(fn (string $c) => DB::raw(self::exigencia($c)." as {$c}"), self::EXIGENCIAS)])
            ->selectRaw('classificacoes.id is not null as classificada_por_ia, favoritos.id is not null as favorito');
    }

    /**
     * @param  array<string, mixed>  $f  filtros validados por FiltroRequest
     * @return LengthAwarePaginator<int, Contratacao>
     */
    public function executar(int $empresaId, array $f): LengthAwarePaginator
    {
        return $this->filtrar($empresaId, $f)->paginate($f['per_page'] ?? 20);
    }

    /**
     * @param  array<string, mixed>  $f  filtros validados por FiltroRequest
     * @return Builder<Contratacao>
     */
    public function filtrar(int $empresaId, array $f): Builder
    {
        $q = $this->comResumo($this->base($empresaId))
            ->where('contratacoes.candidata', ($f['triagem'] ?? null) !== 'descartadas')
            ->when($f['q'] ?? null, fn ($q, $v) => $q->busca($v))
            ->when($f['categoria'] ?? null, fn ($q, $v) => $q->whereIn(DB::raw(self::CATEGORIA), $v))
            ->when($f['uf'] ?? null, fn ($q, $v) => $q->whereIn('contratacoes.uf', $v))
            ->when($f['municipio'] ?? null, fn ($q, $v) => $q->whereIn('contratacoes.municipio_ibge', $v))
            ->when($f['modalidade'] ?? null, fn ($q, $v) => $q->whereIn('contratacoes.modalidade_id', $v))
            ->when($f['situacao'] ?? null, fn ($q, $v) => $q->whereIn('contratacoes.situacao_id', $v))
            ->when(isset($f['valor_min']), fn ($q) => $q->where('contratacoes.valor_estimado', '>=', $f['valor_min']))
            ->when(isset($f['valor_max']), fn ($q) => $q->where('contratacoes.valor_estimado', '<=', $f['valor_max']))
            ->when($f['prazo_ate'] ?? null, fn ($q, $v) => $q->where('contratacoes.data_encerramento', '<=', CarbonImmutable::parse($v)->endOfDay()))
            ->when(isset($f['score_min']), fn ($q) => $q->where('avaliacoes.score', '>=', $f['score_min']))
            ->when($f['abertas'] ?? false, fn ($q) => $q->abertas())
            ->when($f['compativeis'] ?? false, fn ($q) => $q->where('avaliacoes.compativel', true))
            ->when($f['favoritas'] ?? false, fn ($q) => $q->whereNotNull('favoritos.id'));

        isset($f['interesse'])
            ? $q->where('interesses.status', $f['interesse'])
            : $q->where(fn ($q) => $q->whereNull('interesses.status')->orWhere('interesses.status', '!=', 'descartado'));

        foreach (self::EXIGENCIAS as $campo) {
            if ($valor = $f[$campo] ?? null) {
                $q->whereRaw(self::exigencia($campo).' = ?', [$valor]);
            }
        }

        $ordem = $f['ordenar'] ?? 'score';
        $coluna = ['score' => 'avaliacoes.score', 'prazo' => 'contratacoes.data_encerramento', 'valor' => 'contratacoes.valor_estimado', 'publicacao' => 'contratacoes.data_publicacao'][$ordem];
        $direcao = ($f['direcao'] ?? ($ordem === 'prazo' ? 'asc' : 'desc')) === 'asc' ? 'asc' : 'desc';

        return $q->orderByRaw("{$coluna} {$direcao} nulls last")->orderByDesc('contratacoes.id');
    }
}
