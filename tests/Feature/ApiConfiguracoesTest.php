<?php

use App\Modules\Alertas\Models\ConfiguracaoNotificacao;
use App\Modules\Classificacoes\Models\RegraClassificacao;
use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Contratacoes\Models\Orgao;
use App\Modules\Contratos\Models\Contrato;
use App\Modules\Contratos\Models\Fornecedor;
use App\Modules\Empresas\Models\User;
use App\Modules\Monitoramento\Application\Jobs\SincronizarPagina;
use App\Modules\PerfisDeBusca\Application\RecalcularScores;
use App\Modules\PerfisDeBusca\Models\Avaliacao;
use App\Modules\PerfisDeBusca\Models\PerfilBusca;
use Database\Seeders\MunicipioSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Mailer\Exception\TransportException;

beforeEach(function () {
    $this->admin = User::factory()->operador()->create()->fresh();
    $this->perfil = PerfilBusca::daEmpresa($this->admin->empresa_id);
    $this->actingAs($this->admin);
});

function perfilValido(array $troca = []): array
{
    return [...['brasil_todo' => false, 'municipios' => [3529005], 'raio_km' => 50, 'valor_min' => 1000, 'valor_max' => 90000,
        'categorias' => ['site_portal_hospedagem'], 'modalidades' => [8], 'somente_abertas' => true, 'ocultar_atestado' => true,
        'ocultar_prova_conceito' => false, 'ocultar_presencial' => false, 'score_minimo_alerta' => 70,
        'pesos' => ['software' => 40, 'regiao' => 10, 'valor' => 10, 'prazo' => 10, 'complexidade' => 10, 'exigencias' => 10, 'presencial' => 5, 'atestados' => 5]], ...$troca];
}

it('salva o perfil e refaz as notas', function () {
    $this->seed(MunicipioSeeder::class);
    $c = Contratacao::factory()->create(['municipio_ibge' => 1302603, 'uf' => 'AM']);
    app()->call([new RecalcularScores, 'handle']);
    expect(Avaliacao::sole()->compativel)->toBeTrue();
    app()->forgetScopedInstances(); // como o worker faz entre jobs

    $this->putJson('/api/v1/perfil-busca', perfilValido())->assertOk()->assertJsonPath('data.municipios.0.nome', 'Marília');

    expect(Avaliacao::where('contratacao_id', $c->id)->sole()->compativel)->toBeFalse();
});

it('o raio inclui municípios vizinhos', function () {
    $this->seed(MunicipioSeeder::class);
    $assis = Contratacao::factory()->create(['municipio_ibge' => 3504008]);
    $this->perfil->update(['brasil_todo' => false, 'municipios' => [3535507], 'raio_km' => 40]);

    app()->call([new RecalcularScores, 'handle']);
    expect(Avaliacao::where('contratacao_id', $assis->id)->sole()->compativel)->toBeTrue();
});

it('recusa perfil inválido', function (array $troca, string $campo) {
    $this->seed(MunicipioSeeder::class);
    $this->putJson('/api/v1/perfil-busca', perfilValido($troca))->assertStatus(422)->assertJsonValidationErrorFor($campo);
})->with([
    [['valor_max' => 10], 'valor_max'], [['categorias' => []], 'categorias'], [['municipios' => [1]], 'municipios.0'],
    [['raio_km' => 5000], 'raio_km'], [['pesos' => ['software' => 0]], 'pesos.regiao'],
]);

it('usuário comum lê, mas não altera configurações', function () {
    $this->actingAs(User::factory()->create(['empresa_id' => $this->admin->empresa_id])->fresh());
    $this->getJson('/api/v1/perfil-busca')->assertOk();
    $this->putJson('/api/v1/perfil-busca', perfilValido())->assertForbidden();
    $this->putJson('/api/v1/configuracoes/ia', [])->assertForbidden();
    $this->postJson('/api/v1/sincronizacoes')->assertForbidden();
    $this->postJson('/api/v1/atestados', [])->assertForbidden();
});

it('busca municípios sem exigir acento', function () {
    $this->seed(MunicipioSeeder::class);
    $this->getJson('/api/v1/municipios?q=paraguacu pau')->assertOk()->assertJsonPath('data.0.codigo_ibge', 3535507);
});

it('mantém atestados só da própria empresa', function () {
    $dados = ['descricao' => 'Portal municipal', 'cliente' => 'Prefeitura X', 'meses' => 12, 'categorias' => ['site_portal_hospedagem']];
    $id = $this->postJson('/api/v1/atestados', $dados)->assertCreated()->json('data.id');
    $this->putJson("/api/v1/atestados/{$id}", [...$dados, 'meses' => 24])->assertOk()->assertJsonPath('data.meses', 24);

    $this->actingAs(User::factory()->admin()->create()->fresh());
    $this->deleteJson("/api/v1/atestados/{$id}")->assertNotFound();
    $this->getJson('/api/v1/atestados')->assertJsonPath('data', []);
});

it('salva notificações e testa o e-mail relatando o resultado', function (bool $falha) {
    $dados = ['email_ativo' => true, 'emails' => ['a@b.test'], 'alerta_imediato' => true, 'resumo_diario' => false, 'lembretes' => false];
    $this->putJson('/api/v1/configuracoes/notificacoes', $dados)->assertOk()->assertExactJson(['data' => $dados]);
    expect(ConfiguracaoNotificacao::daEmpresa($this->admin->empresa_id)->resumo_diario)->toBeFalse();
    if ($falha) {
        Mail::shouldReceive('html')->andThrow(new TransportException('smtp://usuario:segredo@servidor'));
    }

    $r = $this->postJson('/api/v1/configuracoes/notificacoes/testar')->assertOk()->assertJsonPath('data.email.ok', ! $falha);
    expect($r->content())->not->toContain('segredo');
})->with([false, true]);

it('nunca devolve a chave da IA', function () {
    config(['radar.ia.chave' => 'sk-secreta']);
    $this->putJson('/api/v1/configuracoes/ia', ['ativa' => true, 'modelo' => 'claude-haiku-5-5', 'limite_diario_usd' => 2, 'limite_mensal_usd' => 30])->assertOk();
    $r = $this->getJson('/api/v1/configuracoes/ia')->assertOk()->assertJsonPath('data.chave_configurada', true);
    expect($r->content())->not->toContain('sk-secreta');
});

it('mudar regras refaz a triagem do que já foi baixado', function () {
    Http::fake(['*' => Http::response([])]);
    $c = Contratacao::factory()->create(['objeto' => 'Serviço de geoprocessamento', 'candidata' => false]);

    $this->postJson('/api/v1/configuracoes/regras', ['grupo' => 'software', 'termo' => 'geoprocessamento', 'peso' => 10])->assertCreated();

    expect($c->refresh()->candidata)->toBeTrue();
});

it('desativa e remove regras', function () {
    Queue::fake();
    $regra = RegraClassificacao::first();
    $this->putJson("/api/v1/configuracoes/regras/{$regra->id}", ['grupo' => $regra->grupo, 'termo' => $regra->termo, 'peso' => 5, 'ativo' => false])->assertOk();
    expect($regra->refresh()->ativo)->toBeFalse();
    $this->deleteJson("/api/v1/configuracoes/regras/{$regra->id}")->assertNoContent();
    $this->postJson('/api/v1/configuracoes/regras', ['grupo' => 'inventado', 'termo' => 'x', 'peso' => 5])->assertStatus(422);
});

it('sincroniza sob pedido e lista o histórico', function () {
    Queue::fake();
    $this->postJson('/api/v1/sincronizacoes')->assertAccepted();
    Queue::assertPushed(SincronizarPagina::class);
    $this->getJson('/api/v1/sincronizacoes')->assertOk()->assertJsonPath('data.0.status', 'pendente');
});

it('consulta contratos, resume preços e mascara CPF', function () {
    $orgao = Orgao::create(['cnpj' => '1', 'razao_social' => 'Câmara']);
    $pf = Fornecedor::create(['documento' => '12345678901', 'tipo_pessoa' => 'PF', 'nome' => 'Maria']);
    foreach ([1000, 3000, 8000] as $i => $valor) {
        Contrato::create(['numero_controle_pncp' => "c{$i}", 'orgao_id' => $orgao->id, 'fornecedor_id' => $pf->id, 'objeto' => 'Criação de site', 'categoria' => 'site_portal_hospedagem', 'uf' => 'SP', 'valor' => $valor, 'data_assinatura' => '2026-12-10', 'raw' => []]);
    }

    $r = $this->getJson('/api/v1/contratos?categoria=site_portal_hospedagem&q=site')->assertOk()->assertJsonPath('meta.total', 3);
    expect($r->content())->not->toContain('12345678901');
    $this->getJson('/api/v1/contratos/resumo')->assertOk()
        ->assertJsonPath('data.precos.0.mediana', 3000)->assertJsonPath('data.fornecedores.0.contratos', 3);
});

it('administrador que não opera a instalação não mexe no que vale para todas as empresas', function (string $metodo, string $rota) {
    $this->actingAs(User::factory()->admin()->create()->fresh());
    $this->json($metodo, "/api/v1/{$rota}")->assertForbidden();
})->with([['GET', 'configuracoes/ia'], ['PUT', 'configuracoes/ia'], ['GET', 'configuracoes/regras'], ['POST', 'configuracoes/regras'], ['POST', 'sincronizacoes'], ['GET', 'empresas'], ['POST', 'empresas']]);
