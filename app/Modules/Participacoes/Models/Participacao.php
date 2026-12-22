<?php

namespace App\Modules\Participacoes\Models;

use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Empresas\Models\Empresa;
use App\Modules\Empresas\Models\User;
use App\Modules\Participacoes\Domain\Etapa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property Etapa $etapa
 * @property ?array<string, mixed> $proposta
 */
class Participacao extends Model
{
    protected $table = 'participacoes';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['etapa' => Etapa::class, 'valor_proposta' => 'float', 'proposta' => 'array'];
    }

    /** @return BelongsTo<Contratacao, $this> */
    public function contratacao(): BelongsTo
    {
        return $this->belongsTo(Contratacao::class);
    }

    /** @return BelongsTo<Empresa, $this> */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    /** @return BelongsTo<User, $this> */
    public function responsavel(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ChecklistItem, $this> */
    public function itens(): HasMany
    {
        return $this->hasMany(ChecklistItem::class)->orderBy('id');
    }
}
