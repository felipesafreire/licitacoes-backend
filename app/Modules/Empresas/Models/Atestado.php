<?php

namespace App\Modules\Empresas\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property list<string> $categorias
 * @property ?string $arquivo_caminho
 * @property ?string $arquivo_nome
 */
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
