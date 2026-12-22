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
