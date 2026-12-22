<?php

namespace App\Modules\Participacoes\Models;

use App\Modules\Participacoes\Domain\TipoDocumento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property TipoDocumento $tipo
 * @property ?Carbon $prazo
 */
class ChecklistItem extends Model
{
    protected $table = 'checklist_itens';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['tipo' => TipoDocumento::class, 'concluido' => 'boolean', 'prazo' => 'date'];
    }

    /** @return BelongsTo<Participacao, $this> */
    public function participacao(): BelongsTo
    {
        return $this->belongsTo(Participacao::class);
    }
}
