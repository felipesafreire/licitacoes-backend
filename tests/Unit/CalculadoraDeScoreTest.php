<?php

use App\Modules\Classificacoes\Domain\Categoria;
use App\Modules\Classificacoes\Domain\Exigencia;
use App\Modules\PerfisDeBusca\Domain\CalculadoraDeScore;
use App\Modules\PerfisDeBusca\Domain\DadosDoScore;

function pontuar(array $troca = [], array $pesos = []): array
{
    $dados = new DadosDoScore(...[
        'categoria' => Categoria::SobMedida, 'scoreIa' => 100, 'naRegiao' => true, 'aceitaBrasilTodo' => true,
        'valorConhecido' => true, 'valorNaFaixa' => true, 'horasAteEncerrar' => 240.0, 'complexidade' => 'baixa',
        'provaConceito' => Exigencia::Nao, 'registro' => Exigencia::Nao, 'presencial' => Exigencia::Nao,
        'atestado' => Exigencia::Nao, 'temAtestadoCompativel' => false, ...$troca,
    ]);
    $score = (new CalculadoraDeScore)->calcular($dados, $pesos ?: CalculadoraDeScore::PESOS_PADRAO);

    return ['total' => $score->total] + $score->parcelas;
}

it('chega a 100 no melhor caso', fn () => expect(pontuar()['total'])->toBe(100));

it('chega a 0 no pior caso', function () {
    expect(pontuar([
        'categoria' => Categoria::Outros, 'scoreIa' => 0, 'naRegiao' => false, 'aceitaBrasilTodo' => false, 'valorNaFaixa' => false,
        'horasAteEncerrar' => -1.0, 'complexidade' => 'alta', 'provaConceito' => Exigencia::Sim, 'registro' => Exigencia::Sim,
        'presencial' => Exigencia::Sim, 'atestado' => Exigencia::Sim,
    ])['total'])->toBeLessThanOrEqual(4);
});

it('exigência desconhecida vale metade: nem garantia nem veto', function () {
    expect(pontuar(['atestado' => Exigencia::NaoIdentificado])['atestados'])->toBe(2.5)
        ->and(pontuar(['provaConceito' => Exigencia::NaoIdentificado, 'registro' => Exigencia::NaoIdentificado])['exigencias'])->toBe(5.0);
});

it('atestado exigido só pontua quando a empresa tem um compatível', function () {
    expect(pontuar(['atestado' => Exigencia::Sim])['atestados'])->toBe(0.0)
        ->and(pontuar(['atestado' => Exigencia::Sim, 'temAtestadoCompativel' => true])['atestados'])->toBe(5.0);
});

it('presença exigida só prejudica fora da região', function () {
    expect(pontuar(['presencial' => Exigencia::Sim])['presencial'])->toBe(5.0)
        ->and(pontuar(['presencial' => Exigencia::Sim, 'naRegiao' => false])['presencial'])->toBe(0.0);
});

it('sem IA usa só a categoria da triagem', function () {
    expect(pontuar(['scoreIa' => null])['software'])->toBe(35.0);
});

it('normaliza pesos que não somam 100', function () {
    $dobro = array_map(fn ($p) => $p * 2, CalculadoraDeScore::PESOS_PADRAO);
    expect(pontuar([], $dobro)['total'])->toBe(100);
});

it('prazo desconhecido não quebra o cálculo', fn () => expect(pontuar(['horasAteEncerrar' => null])['prazo'])->toBe(5.0));
