<?php

namespace App\Modules\Classificacoes\Models;

use Illuminate\Database\Eloquent\Model;

class ConfiguracaoIa extends Model
{
    protected $table = 'configuracoes_ia';

    protected $fillable = ['id', 'ativa', 'modelo', 'limite_diario_usd', 'limite_mensal_usd'];

    protected function casts(): array
    {
        return ['ativa' => 'boolean', 'limite_diario_usd' => 'float', 'limite_mensal_usd' => 'float'];
    }

    public static function atual(): self
    {
        return self::firstOrCreate(['id' => 1], [
            'ativa' => true,
            'modelo' => config('radar.ia.modelo'),
            'limite_diario_usd' => config('radar.ia.limite_diario_usd'),
            'limite_mensal_usd' => config('radar.ia.limite_mensal_usd'),
        ]);
    }
}
