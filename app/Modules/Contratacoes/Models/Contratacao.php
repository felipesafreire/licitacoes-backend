<?php

namespace App\Modules\Contratacoes\Models;

use App\Modules\Classificacoes\Domain\Exigencia;
use App\Modules\Classificacoes\Models\Classificacao;
use App\Modules\Editais\Models\LeituraEdital;
use App\Modules\Participacoes\Models\Participacao;
use App\Support\Texto;
use Database\Factories\ContratacaoFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property array<string, mixed> $raw
 * @property ?Carbon $data_publicacao
 * @property ?Carbon $data_abertura
 * @property ?Carbon $data_encerramento
 * @property ?Carbon $data_atualizacao_pncp
 * @property ?Carbon $enriquecida_em
 * @property ?list<string> $triagem_termos
 */
class Contratacao extends Model
{
    /** @use HasFactory<ContratacaoFactory> */
    use HasFactory;

    public const int DIVULGADA = 1;

    public const int REVOGADA = 2;

    public const int ANULADA = 3;

    public const int SUSPENSA = 4;

    protected $table = 'contratacoes';

    protected $guarded = [];

    protected $hidden = ['raw', 'busca'];

    protected function casts(): array
    {
        return [
            'raw' => 'array',
            'triagem_termos' => 'array',
            'srp' => 'boolean',
            'candidata' => 'boolean',
            'valor_estimado' => 'float',
            'valor_homologado' => 'float',
            'data_publicacao' => 'datetime',
            'data_abertura' => 'datetime',
            'data_encerramento' => 'datetime',
            'data_atualizacao_pncp' => 'datetime',
            'enriquecida_em' => 'datetime',
        ];
    }

    /** @return BelongsTo<Orgao, $this> */
    public function orgao(): BelongsTo
    {
        return $this->belongsTo(Orgao::class);
    }

    /** @return HasMany<Item, $this> */
    public function itens(): HasMany
    {
        return $this->hasMany(Item::class)->orderBy('numero');
    }

    /** @return HasMany<Arquivo, $this> */
    public function arquivos(): HasMany
    {
        return $this->hasMany(Arquivo::class)->orderBy('sequencial');
    }

    /** @return HasMany<ContratacaoAlteracao, $this> */
    public function alteracoes(): HasMany
    {
        return $this->hasMany(ContratacaoAlteracao::class)->latest('detectada_em')->latest('id');
    }

    /** @return HasOne<Classificacao, $this> */
    public function classificacao(): HasOne
    {
        return $this->hasOne(Classificacao::class)->where('atual', true);
    }

    /** @return HasOne<LeituraEdital, $this> */
    public function leitura(): HasOne
    {
        return $this->hasOne(LeituraEdital::class);
    }

    /** @return HasMany<Participacao, $this> */
    public function participacoes(): HasMany
    {
        return $this->hasMany(Participacao::class);
    }

    /** A IA vale quando chegou a uma conclusão; senão, vale a leitura por regras do edital. */
    public function exigencia(string $campo): Exigencia
    {
        $ia = Exigencia::from($this->classificacao->{$campo} ?? Exigencia::NaoIdentificado->value);

        return $ia !== Exigencia::NaoIdentificado ? $ia : Exigencia::from($this->leitura->{$campo} ?? Exigencia::NaoIdentificado->value);
    }

    /** @param Builder<Contratacao> $query */
    #[Scope]
    protected function abertas(Builder $query): void
    {
        $query->where('contratacoes.situacao_id', self::DIVULGADA)
            ->where('contratacoes.data_encerramento', '>', now());
    }

    /** @param Builder<Contratacao> $query */
    #[Scope]
    protected function busca(Builder $query, string $termo): void
    {
        $query->whereRaw("contratacoes.busca @@ websearch_to_tsquery('portuguese', ?)", [Texto::paraBusca($termo)]);
    }

    public function estaAberta(): bool
    {
        return $this->situacao_id === self::DIVULGADA && $this->data_encerramento?->isFuture() === true;
    }

    public function linkPncp(): string
    {
        return "https://pncp.gov.br/app/editais/{$this->orgao->cnpj}/{$this->ano}/{$this->sequencial}";
    }

    protected static function newFactory(): ContratacaoFactory
    {
        return ContratacaoFactory::new();
    }
}
