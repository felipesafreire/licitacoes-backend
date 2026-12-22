<?php

namespace Database\Factories;

use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Contratacoes\Models\Orgao;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Contratacao> */
class ContratacaoFactory extends Factory
{
    protected $model = Contratacao::class;

    public function definition(): array
    {
        $cnpj = fake()->unique()->numerify('##############');
        $seq = fake()->numberBetween(1, 999999);

        return [
            'numero_controle_pncp' => sprintf('%s-1-%06d/2026', $cnpj, $seq),
            'orgao_id' => fn () => Orgao::create(['cnpj' => $cnpj, 'razao_social' => 'Prefeitura de Teste'])->id,
            'ano' => 2026,
            'sequencial' => $seq,
            'uf' => 'SP',
            'municipio_ibge' => 3535507,
            'municipio_nome' => 'Paraguaçu Paulista',
            'modalidade_id' => 8,
            'modalidade_nome' => 'Dispensa',
            'situacao_id' => Contratacao::DIVULGADA,
            'situacao_nome' => 'Divulgada no PNCP',
            'objeto' => 'Desenvolvimento de sistema web sob medida',
            'valor_estimado' => 50000,
            'data_publicacao' => now()->subDay(),
            'data_abertura' => now()->subDay(),
            'data_encerramento' => now()->addDays(10),
            'candidata' => true,
            'triagem_categoria' => 'desenvolvimento_sob_medida',
            'hash_conteudo' => str_repeat('0', 64),
            'raw' => [],
        ];
    }
}
