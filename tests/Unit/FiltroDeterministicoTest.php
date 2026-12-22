<?php

use App\Modules\Classificacoes\Domain\Categoria;
use App\Modules\Classificacoes\Domain\FiltroDeterministico;

function filtro(): FiltroDeterministico
{
    return new FiltroDeterministico(require __DIR__.'/../../database/data/regras_classificacao.php');
}

it('reconhece as categorias', function (string $objeto, Categoria $categoria, bool $candidata) {
    expect(filtro()->avaliar($objeto))->categoria->toBe($categoria)->candidata->toBe($candidata);
})->with([
    ['Contratação de empresa para desenvolvimento de sistema web sob medida', Categoria::SobMedida, true],
    ['Desenvolvimento de aplicativo para Android e iOS', Categoria::SobMedida, true],
    ['Criação e hospedagem de site institucional da Câmara Municipal', Categoria::Site, true],
    ['Locação de software de gestão pública, com licenciamento de uso', Categoria::Saas, true],
    ['Cessão de direito de uso de software de gestão pública para a Prefeitura', Categoria::Saas, true],
    ['Locação de Sistema On-Line de Gerenciamento de Consultas e Exames', Categoria::Saas, true],
    ['Aquisição de licenças Microsoft Office 365', Categoria::Revenda, false],
    ['Aquisição de computadores e impressoras', Categoria::Outros, false],
]);

it('ignora termos amplos fora do contexto de software', function (string $objeto) {
    expect(filtro()->avaliar($objeto)->candidata)->toBeFalse();
})->with([
    'Aquisição de medicamentos para o Sistema Único de Saúde',
    'Sistema de Registro de Preços para manutenção de veículos',
    'Manutenção do sistema de drenagem urbana',
    '[Portal de Compras Públicas] - Aquisição de merenda',
    'Implantação de pavimentação asfáltica',
    'Desenvolvimento de atividades esportivas',
    'O edital está disponível no site da prefeitura',
    // Casos reais do PNCP em dezembro de 2026.
    'Contratação de empresa visando cessão de uso de espaço físico, onerosa, para exploração de lanchonete e restaurante',
    'Cessão de uso, a título oneroso, de parcela de imóvel, destinada à exploração de atividade de barbearia',
    'Credenciamento para serviços de divulgação em carro de som e locação de sistemas de som de pequeno, médio e grande porte',
    'Aquisição de uma estação de trabalho para pesquisa e ensino em Inteligência Artificial',
    'Credenciamento de pessoa jurídicas do ramo de website, emissoras de rádio com frequência modulada (FM) e mídias digitais',
    'Contratação de serviços de publicidade em jornais de circulação regional e no sítio eletrônico',
]);

it('dá o mesmo resultado com caixa alta, sem acento e com quebras de linha', function () {
    $a = filtro()->avaliar('Criação de site e hospedagem');
    $b = filtro()->avaliar("CRIACAO  DE\r\nSITE E HOSPEDAGEM");

    expect($b)->toEqual($a)->and($a->candidata)->toBeTrue();
});

it('explica os termos que pesaram', function () {
    expect(filtro()->avaliar('Desenvolvimento de software')->termos)->toContain('software');
});

it('não falha com texto vazio', function () {
    expect(filtro()->avaliar(''))->candidata->toBeFalse()->categoria->toBe(Categoria::Outros);
});

it('acerta em objetos reais de dezembro de 2026, rotulados à mão', function () {
    $filtro = new FiltroDeterministico(require __DIR__.'/../../database/data/regras_classificacao.php');
    $casos = collect(json_decode(file_get_contents(__DIR__.'/../Fixtures/triagem.json'), true));
    [$relevantes, $ruido] = $casos->partition('relevante');
    $perdidos = $relevantes->reject(fn ($c) => $filtro->avaliar($c['objeto'])->candidata)->pluck('objeto');
    $indevidos = $ruido->filter(fn ($c) => $filtro->avaliar($c['objeto'])->candidata)->pluck('objeto');

    // Perder uma oportunidade custa mais que analisar uma a mais; por isso os limites são diferentes.
    expect($perdidos->count() / $relevantes->count())->toBeLessThanOrEqual(0.05, $perdidos->implode("\n"))
        ->and($indevidos->count() / $ruido->count())->toBeLessThanOrEqual(0.2, $indevidos->implode("\n"));
});
