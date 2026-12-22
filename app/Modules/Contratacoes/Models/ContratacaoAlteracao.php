<?php

namespace App\Modules\Contratacoes\Models;

use Illuminate\Database\Eloquent\Model;

class ContratacaoAlteracao extends Model
{
    protected $table = 'contratacao_alteracoes';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['detectada_em' => 'datetime'];
    }
}
