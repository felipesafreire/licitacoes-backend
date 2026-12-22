<?php

namespace App\Modules\PerfisDeBusca\Models;

use Illuminate\Database\Eloquent\Model;

class Avaliacao extends Model
{
    protected $table = 'avaliacoes';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['parcelas' => 'array', 'compativel' => 'boolean'];
    }
}
