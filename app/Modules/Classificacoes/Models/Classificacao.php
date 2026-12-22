<?php

namespace App\Modules\Classificacoes\Models;

use Illuminate\Database\Eloquent\Model;

class Classificacao extends Model
{
    public const string OK = 'ok';

    public const string ERRO = 'erro';

    protected $table = 'classificacoes';

    protected $guarded = [];

    protected $hidden = ['texto_analisado', 'resposta'];

    protected function casts(): array
    {
        return ['atual' => 'boolean', 'evidencias' => 'array', 'resposta' => 'array', 'custo_usd' => 'float'];
    }
}
