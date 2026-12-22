<?php

namespace Database\Seeders;

use App\Modules\Classificacoes\Models\RegraClassificacao;
use Illuminate\Database\Seeder;

class RegraClassificacaoSeeder extends Seeder
{
    /** Só cria o que falta: ajustes feitos na tela de configurações são preservados. */
    public function run(): void
    {
        $agora = now();
        RegraClassificacao::insertOrIgnore(array_map(
            fn (array $r) => $r + ['ativo' => true, 'created_at' => $agora, 'updated_at' => $agora],
            require database_path('data/regras_classificacao.php'),
        ));
    }
}
