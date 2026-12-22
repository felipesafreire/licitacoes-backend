<?php

namespace App\Modules\Classificacoes\Models;

use Illuminate\Database\Eloquent\Model;

class RegraClassificacao extends Model
{
    protected $table = 'regras_classificacao';

    protected $fillable = ['grupo', 'termo', 'peso', 'ativo'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'peso' => 'integer'];
    }
}
