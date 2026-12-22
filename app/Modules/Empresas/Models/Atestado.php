<?php

namespace App\Modules\Empresas\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** @property list<string> $categorias */
class Atestado extends Model
{
    use SoftDeletes;

    protected $table = 'atestados_empresa';

    protected $fillable = ['descricao', 'cliente', 'meses', 'categorias'];

    protected function casts(): array
    {
        return ['categorias' => 'array'];
    }
}
