<?php

namespace App\Modules\Assinaturas\Models;

use Illuminate\Database\Eloquent\Model;

/** @property float $preco */
class Plano extends Model
{
    protected $table = 'planos';

    protected $fillable = ['nome', 'preco', 'limite_usuarios', 'ativo'];

    protected function casts(): array
    {
        return ['preco' => 'float', 'limite_usuarios' => 'integer', 'ativo' => 'boolean'];
    }
}
