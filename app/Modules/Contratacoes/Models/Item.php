<?php

namespace App\Modules\Contratacoes\Models;

use Illuminate\Database\Eloquent\Model;

class Item extends Model
{
    protected $table = 'itens';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['raw' => 'array'];
    }
}
