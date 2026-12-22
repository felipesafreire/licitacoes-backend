<?php

namespace App\Modules\Contratos\Models;

use App\Modules\Contratacoes\Models\Orgao;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property ?Carbon $data_assinatura
 * @property ?Carbon $vigencia_fim
 */
class Contrato extends Model
{
    protected $guarded = [];

    protected $hidden = ['raw'];

    protected function casts(): array
    {
        return ['raw' => 'array', 'valor' => 'float', 'data_assinatura' => 'date', 'vigencia_inicio' => 'date', 'vigencia_fim' => 'date'];
    }

    /** @return BelongsTo<Fornecedor, $this> */
    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class);
    }

    /** @return BelongsTo<Orgao, $this> */
    public function orgao(): BelongsTo
    {
        return $this->belongsTo(Orgao::class);
    }
}
