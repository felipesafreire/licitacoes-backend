<?php

namespace App\Modules\Assinaturas\Models;

use Illuminate\Database\Eloquent\Model;

class ConfiguracaoComercial extends Model
{
    protected $table = 'configuracoes_comerciais';

    protected $fillable = ['id', 'cadastro_aberto', 'dias_teste', 'url_termos'];

    protected function casts(): array
    {
        return ['cadastro_aberto' => 'boolean', 'dias_teste' => 'integer'];
    }

    public static function atual(): self
    {
        return self::firstOrCreate(['id' => 1], ['cadastro_aberto' => false, 'dias_teste' => 14, 'url_termos' => null]);
    }
}
