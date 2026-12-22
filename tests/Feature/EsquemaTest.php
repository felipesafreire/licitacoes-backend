<?php

use App\Modules\Contratacoes\Models\Contratacao;
use Illuminate\Database\UniqueConstraintViolationException;

it('impede duas contratações com o mesmo número de controle do PNCP', function () {
    Contratacao::factory()->create(['numero_controle_pncp' => '1-1-000001/2026']);
    Contratacao::factory()->create(['numero_controle_pncp' => '1-1-000001/2026']);
})->throws(UniqueConstraintViolationException::class);

it('encontra texto ignorando acento, caixa e flexão', function (string $termo) {
    $c = Contratacao::factory()->create(['objeto' => 'CRIAÇÃO DE PORTAIS INSTITUCIONAIS']);
    Contratacao::factory()->create(['objeto' => 'Compra de merenda']);

    expect(Contratacao::busca($termo)->pluck('id')->all())->toBe([$c->id]);
})->with(['criacao', 'criação', 'portal institucional', 'Portais']);

it('não quebra com sintaxe estranha na busca', function () {
    expect(Contratacao::busca("' & ! ( :*")->count())->toBe(0);
});

it('considera aberta só a divulgada com encerramento futuro', function () {
    $aberta = Contratacao::factory()->create(['situacao_id' => 1, 'data_encerramento' => now()->addDay()]);
    Contratacao::factory()->create(['situacao_id' => 1, 'data_encerramento' => now()->subMinute()]);
    Contratacao::factory()->create(['situacao_id' => 1, 'data_encerramento' => null]);
    Contratacao::factory()->create(['situacao_id' => 4, 'data_encerramento' => now()->addDay()]);

    expect(Contratacao::abertas()->pluck('id')->all())->toBe([$aberta->id]);
});
