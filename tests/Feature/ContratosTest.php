<?php

use App\Modules\Contratacoes\Application\ResultadoGravacao;
use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Contratos\Application\GravarContrato;
use App\Modules\Contratos\Models\Contrato;
use App\Modules\Empresas\Models\User;

function contratoPncp(array $troca = []): array
{
    return array_replace(json_decode(file_get_contents(base_path('tests/Fixtures/pncp/contratos.json')), true)['data'][0], $troca);
}

it('guarda contrato ligado a contratação candidata, com fornecedor e categoria', function () {
    Contratacao::factory()->create(['numero_controle_pncp' => '83551549000100-1-000102/2026', 'triagem_categoria' => 'site_portal_hospedagem']);

    expect(app(GravarContrato::class)->executar(contratoPncp()))->toBe(ResultadoGravacao::Nova);
    expect(Contrato::with('fornecedor')->sole())->categoria->toBe('site_portal_hospedagem')->valor->toBe(11890.0)
        ->fornecedor->nome->toBe('LUKSTEL AUTOMACAO LTDA');
});

it('guarda contrato de software sem contratação conhecida', function () {
    app(GravarContrato::class)->executar(contratoPncp(['objetoContrato' => 'Criação de site institucional']));
    expect(Contrato::sole()->categoria)->toBe('site_portal_hospedagem');
});

it('descarta contrato sem relação com software e não duplica os guardados', function () {
    $gravar = app(GravarContrato::class);
    $gravar->executar(contratoPncp(['objetoContrato' => 'Merenda escolar']));
    expect(Contrato::count())->toBe(0);

    $site = contratoPncp(['objetoContrato' => 'Criação de site institucional']);
    $gravar->executar($site);
    $gravar->executar(['valorGlobal' => 99] + $site);
    expect(Contrato::sole()->valor)->toBe(99.0);
});

it('exporta contratos em CSV com os filtros da tela', function () {
    app(GravarContrato::class)->executar(contratoPncp(['objetoContrato' => 'Criação de site institucional']));
    $this->actingAs(User::factory()->create()->fresh());

    expect($this->get('/api/v1/contratos/exportar')->assertOk()->streamedContent())->toContain('Criação de site institucional')->toContain('LUKSTEL')
        ->and($this->get('/api/v1/contratos/exportar?q=inexistente')->streamedContent())->not->toContain('LUKSTEL');
});
