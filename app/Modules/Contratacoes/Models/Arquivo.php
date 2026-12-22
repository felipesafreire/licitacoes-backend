<?php

namespace App\Modules\Contratacoes\Models;

use App\Modules\Editais\Models\DocumentoLido;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Arquivo extends Model
{
    /** Situações da leitura; null é "ainda não lido". */
    public const string LENDO = 'lendo';

    public const string LIDO = 'lido';

    public const string FALHOU = 'falhou';

    protected $table = 'arquivos';

    protected $guarded = [];

    /** @return BelongsTo<Contratacao, $this> */
    public function contratacao(): BelongsTo
    {
        return $this->belongsTo(Contratacao::class);
    }

    /** @return HasMany<DocumentoLido, $this> */
    public function documentos(): HasMany
    {
        return $this->hasMany(DocumentoLido::class)->orderBy('id');
    }

    protected function casts(): array
    {
        return ['raw' => 'array'];
    }
}
