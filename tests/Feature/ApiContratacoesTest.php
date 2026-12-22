<?php

use App\Modules\Classificacoes\Application\Jobs\ClassificarContratacao;
use App\Modules\Classificacoes\Models\Classificacao;
use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Empresas\Models\User;
use App\Modules\PerfisDeBusca\Application\AvaliarContratacao;
use App\Modules\PerfisDeBusca\Models\PerfilBusca;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->user = User::factory()->create()->fresh();
    PerfilBusca::daEmpresa($this->user->empresa_id);
    $this->actingAs($this->user);
});

function licitacao(array $dados = [], array $ia = []): Contratacao
{
    $c = Contratacao::factory()->create($dados);
    if ($ia) {
        Classificacao::create(['contratacao_id' => $c->id, 'atual' => true, 'status' => 'ok', 'categoria' => 'desenvolvimento_sob_medida', ...$ia]);
    }
    app(AvaliarContratacao::class)->executar($c, alertar: false);

    return $c;
}

it('exige sessão', function (string $metodo, string $rota) {
    app('auth')->forgetGuards();
    $this->json($metodo, "/api/v1/{$rota}")->assertUnauthorized();
})->with([['GET', 'contratacoes'], ['GET', 'dashboard'], ['PUT', 'perfil-busca'], ['GET', 'contratos'], ['GET', 'sincronizacoes'], ['PUT', 'configuracoes/ia']]);

it('lista só candidatas, da maior nota para a menor, sem o JSON bruto', function () {
    $longe = licitacao(['uf' => 'AM', 'municipio_ibge' => 1302603, 'municipio_nome' => 'Manaus']);
    $perto = licitacao();
    licitacao(['candidata' => false, 'triagem_categoria' => 'outros']);

    $this->getJson('/api/v1/contratacoes')->assertOk()
        ->assertJsonPath('data.*.id', [$perto->id, $longe->id])
        ->assertJsonPath('meta.total', 2)
        ->assertJsonMissingPath('data.0.raw')
        ->assertJsonStructure(['data' => [['objeto', 'orgao', 'municipio', 'uf', 'valor_estimado', 'data_encerramento', 'aberta', 'categoria', 'score', 'exigencias', 'interesse', 'favorito']]]);
});

it('aplica cada filtro', function (string $filtro, array $sim, array $nao, array $iaSim = [], array $iaNao = []) {
    $esperada = licitacao($sim, $iaSim);
    licitacao($nao, $iaNao);

    $this->getJson("/api/v1/contratacoes?{$filtro}")->assertOk()->assertJsonPath('data.*.id', [$esperada->id]);
})->with([
    'texto' => ['q=chatbot', ['objeto' => 'Criação de chatbot'], []],
    'categoria da triagem' => ['categoria[]=site_portal_hospedagem', ['triagem_categoria' => 'site_portal_hospedagem'], []],
    'categoria da IA vence a triagem' => ['categoria[]=saas_aluguel', [], ['triagem_categoria' => 'saas_aluguel'], ['categoria' => 'saas_aluguel'], ['categoria' => 'outros']],
    'uf' => ['uf[]=MG', ['uf' => 'MG'], []],
    'município' => ['municipio[]=3529005', ['municipio_ibge' => 3529005], []],
    'modalidade' => ['modalidade[]=6', ['modalidade_id' => 6], []],
    'situação' => ['situacao[]=4', ['situacao_id' => 4], []],
    'valor' => ['valor_min=1000&valor_max=2000', ['valor_estimado' => 1500], ['valor_estimado' => 2500]],
    'prazo' => ['prazo_ate=2099-01-01&abertas=1', ['data_encerramento' => '2098-12-31'], ['data_encerramento' => '2099-06-01']],
    'abertas' => ['abertas=1', [], ['data_encerramento' => '2020-01-01']],
    'score' => ['score_min=60', [], ['triagem_categoria' => 'outros', 'uf' => 'AM', 'municipio_ibge' => 1302603]],
    'compatíveis' => ['compativeis=1', [], ['triagem_categoria' => 'saas_aluguel']],
    'atestado' => ['exige_atestado=nao', [], [], ['exige_atestado' => 'nao'], ['exige_atestado' => 'sim']],
    'triagem descartada' => ['triagem=descartadas', ['candidata' => false], []],
]);

it('recusa filtros inválidos', function (string $filtro) {
    $this->getJson("/api/v1/contratacoes?{$filtro}")->assertStatus(422);
})->with(['per_page=1000', 'ordenar=raw', 'categoria[]=xyz', 'valor_min=abc', 'score_min=101', 'uf=SP']);

it('não aumenta o número de consultas com o tamanho da página', function () {
    $contar = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/v1/contratacoes')->assertOk();

        return count(DB::getQueryLog());
    };
    licitacao();
    $contar();
    $uma = $contar();
    foreach (range(1, 8) as $_) {
        licitacao();
    }
    expect($contar())->toBe($uma);
});

it('mostra o detalhe com evidências, parcelas da nota e links', function () {
    $c = licitacao([], ['exige_atestado' => 'sim', 'evidencias' => ['exige_atestado' => 'atestado de 6 meses'], 'resumo' => 'Portal novo']);
    $c->itens()->create(['numero' => 1, 'descricao' => 'Portal', 'raw' => []]);

    $this->getJson("/api/v1/contratacoes/{$c->id}")->assertOk()
        ->assertJsonPath('data.classificacao.evidencias.exige_atestado', 'atestado de 6 meses')
        ->assertJsonPath('data.itens.0.descricao', 'Portal')
        ->assertJsonPath('data.link_pncp', "https://pncp.gov.br/app/editais/{$c->orgao->cnpj}/2026/{$c->sequencial}")
        ->assertJsonStructure(['data' => ['score_parcelas' => ['software', 'regiao']]]);
});

it('não expõe link com esquema perigoso', function () {
    $c = licitacao(['link_origem' => 'javascript:alert(1)']);
    $this->getJson("/api/v1/contratacoes/{$c->id}")->assertJsonPath('data.link_origem', null);
});

it('descartar tira da lista e desfazer devolve', function () {
    $c = licitacao();
    $this->putJson("/api/v1/contratacoes/{$c->id}/interesse", ['status' => 'descartado'])->assertOk();
    $this->getJson('/api/v1/contratacoes')->assertJsonPath('meta.total', 0);
    $this->getJson('/api/v1/contratacoes?interesse=descartado')->assertJsonPath('meta.total', 1);

    $this->putJson("/api/v1/contratacoes/{$c->id}/interesse", ['status' => null])->assertOk();
    $this->getJson('/api/v1/contratacoes')->assertJsonPath('meta.total', 1);
});

it('favorita e filtra favoritas', function () {
    $c = licitacao();
    licitacao();
    $this->putJson("/api/v1/contratacoes/{$c->id}/favorito", ['favorito' => true])->assertOk();
    $this->putJson("/api/v1/contratacoes/{$c->id}/favorito", ['favorito' => true])->assertOk();
    $this->getJson('/api/v1/contratacoes?favoritas=1')->assertJsonPath('data.*.id', [$c->id]);
});

it('isola interesse, favorito e anotações entre empresas', function () {
    $c = licitacao();
    $this->putJson("/api/v1/contratacoes/{$c->id}/interesse", ['status' => 'interessado']);
    $nota = $this->postJson("/api/v1/contratacoes/{$c->id}/anotacoes", ['texto' => 'Ligar amanhã'])->assertCreated()->json('data.id');

    $outra = User::factory()->create()->fresh();
    PerfilBusca::daEmpresa($outra->empresa_id);
    $this->actingAs($outra);

    $this->getJson("/api/v1/contratacoes/{$c->id}")->assertJsonPath('data.interesse', null);
    $this->getJson("/api/v1/contratacoes/{$c->id}/anotacoes")->assertJsonPath('data', []);
    $this->deleteJson("/api/v1/anotacoes/{$nota}")->assertNotFound();
});

it('só o autor ou um administrador apaga a anotação', function () {
    $c = licitacao();
    $nota = $this->postJson("/api/v1/contratacoes/{$c->id}/anotacoes", ['texto' => 'x'])->json('data.id');
    $colega = User::factory()->create(['empresa_id' => $this->user->empresa_id])->fresh();

    $this->actingAs($colega)->deleteJson("/api/v1/anotacoes/{$nota}")->assertForbidden();
    $this->actingAs($this->user)->deleteJson("/api/v1/anotacoes/{$nota}")->assertNoContent();
});

it('reclassifica em segundo plano e avisa quando a IA está indisponível', function () {
    Queue::fake();
    $c = licitacao();
    $this->postJson("/api/v1/contratacoes/{$c->id}/reclassificar")->assertStatus(409)->assertJsonPath('motivo', 'sem_chave');

    config(['radar.ia.chave' => 'x']);
    $this->postJson("/api/v1/contratacoes/{$c->id}/reclassificar")->assertAccepted();
    Queue::assertPushed(ClassificarContratacao::class, fn ($j) => $j->forcar);
});

it('mostra o histórico de alterações', function () {
    $c = licitacao();
    $c->alteracoes()->create(['campo' => 'situacao_nome', 'de' => 'Divulgada no PNCP', 'para' => 'Suspensa', 'detectada_em' => now()]);
    $this->getJson("/api/v1/contratacoes/{$c->id}/historico")->assertOk()->assertJsonPath('data.alteracoes.0.para', 'Suspensa');
});

it('resume o painel', function () {
    licitacao(['valor_estimado' => 1000]);
    licitacao(['valor_estimado' => 500, 'data_encerramento' => now()->addDays(30)]);
    licitacao(['data_encerramento' => now()->subDay()]);

    $this->getJson('/api/v1/dashboard')->assertOk()
        ->assertJsonPath('data.total', 3)->assertJsonPath('data.abertas', 2)
        ->assertJsonPath('data.valor_abertas', 1500)
        ->assertJsonPath('data.ia.impedimento', 'sem_chave')
        ->assertJsonStructure(['data' => ['novas', 'encerrando', 'por_categoria', 'por_uf', 'evolucao', 'melhores', 'ultima_sincronizacao', 'servicos' => ['worker', 'agendador', 'filas']]]);
});

it('exporta a lista filtrada em CSV, sem deixar fórmula de terceiros ativa', function () {
    licitacao(['objeto' => '=HYPERLINK("http://mal.test")', 'valor_estimado' => 1234.5]);
    licitacao(['uf' => 'AM']);

    $csv = $this->get('/api/v1/contratacoes/exportar?uf[]=SP')->assertOk()->assertDownload('licitacoes.csv')->streamedContent();
    $linhas = array_filter(explode("\n", $csv));
    expect($linhas)->toHaveCount(2)
        ->and($linhas[0])->toStartWith("\xEF\xBB\xBFNota;Objeto")
        ->and($linhas[1])->toContain("'=HYPERLINK")->toContain('1234,50');
});
