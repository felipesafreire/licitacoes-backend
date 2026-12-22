<?php

namespace App\Modules\PerfisDeBusca\Models;

use App\Modules\Classificacoes\Domain\Categoria;
use App\Modules\PerfisDeBusca\Domain\CalculadoraDeScore;
use Illuminate\Database\Eloquent\Model;

/**
 * @property list<int> $municipios
 * @property list<string> $categorias
 * @property list<int> $modalidades
 * @property array<string, int|float> $pesos
 */
class PerfilBusca extends Model
{
    protected $table = 'perfis_busca';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'municipios' => 'array', 'categorias' => 'array', 'modalidades' => 'array', 'pesos' => 'array',
            'brasil_todo' => 'boolean', 'somente_abertas' => 'boolean',
            'ocultar_atestado' => 'boolean', 'ocultar_prova_conceito' => 'boolean', 'ocultar_presencial' => 'boolean',
            'valor_min' => 'float', 'valor_max' => 'float',
        ];
    }

    /** Região padrão: Paraguaçu Paulista, Marília e Assis (SP), com o resto do país valendo menos. */
    public static function daEmpresa(int $empresaId): self
    {
        return self::firstOrCreate(['empresa_id' => $empresaId], [
            'nome' => 'Perfil principal',
            'brasil_todo' => true,
            'municipios' => [3535507, 3529005, 3504008],
            'raio_km' => 60,
            'categorias' => [Categoria::SobMedida->value, Categoria::Site->value],
            'modalidades' => [],
            'somente_abertas' => true,
            'ocultar_atestado' => false,
            'ocultar_prova_conceito' => false,
            'ocultar_presencial' => false,
            'score_minimo_alerta' => 60,
            'pesos' => CalculadoraDeScore::PESOS_PADRAO,
        ]);
    }
}
