<?php

namespace App\Modules\Empresas\Models;

use App\Modules\Assinaturas\Models\Plano;
use Database\Factories\EmpresaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property ?Carbon $acesso_ate Último dia de acesso; null é sem prazo.
 * @property ?array<string, string|null> $dados_proposta CNPJ, endereço, representante e banco impressos na proposta.
 */
class Empresa extends Model
{
    /** @use HasFactory<EmpresaFactory> */
    use HasFactory;

    protected $fillable = ['nome', 'ativa', 'plano_id', 'acesso_ate', 'gateway_cliente', 'gateway_assinatura'];

    protected function casts(): array
    {
        return ['ativa' => 'boolean', 'acesso_ate' => 'date', 'dados_proposta' => 'encrypted:array'];
    }

    /** Tem CPF e conta: só sai pela rota própria. */
    protected $hidden = ['dados_proposta'];

    public function acessoEmDia(): bool
    {
        return $this->acesso_ate === null || $this->acesso_ate->gte(today());
    }

    /** @param Builder<Empresa> $query */
    public function scopeComAcesso(Builder $query): void
    {
        $query->where('ativa', true)->where(fn ($q) => $q->whereNull('acesso_ate')->orWhere('acesso_ate', '>=', today()));
    }

    /** @return BelongsTo<Plano, $this> */
    public function plano(): BelongsTo
    {
        return $this->belongsTo(Plano::class);
    }

    /** @return HasMany<User, $this> */
    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class);
    }

    protected static function newFactory(): EmpresaFactory
    {
        return EmpresaFactory::new();
    }
}
