<?php

namespace App\Modules\Contratacoes\Models;

use Illuminate\Database\Eloquent\Model;

class Arquivo extends Model
{
    protected $table = 'arquivos';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['raw' => 'array'];
    }
}
