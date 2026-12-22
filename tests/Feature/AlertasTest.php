<?php

use App\Modules\Alertas\Application\Jobs\EnviarAlerta;
use App\Modules\Alertas\Application\Mensagens;
use App\Modules\Alertas\Models\AlertaEnviado;
use App\Modules\Alertas\Models\ConfiguracaoNotificacao;
use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Empresas\Models\Empresa;
use App\Modules\PerfisDeBusca\Application\AvaliarContratacao;
use App\Modules\PerfisDeBusca\Models\PerfilBusca;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config(['radar.telegram.token' => '123:segredo']);
    $this->empresa = Empresa::factory()->create();
    $this->perfil = PerfilBusca::daEmpresa($this->empresa->id);
    $this->config = ConfiguracaoNotificacao::daEmpresa($this->empresa->id);
    $this->config->update(['email_ativo' => true, 'emails' => ['ana@empresa.test'], 'telegram_ativo' => true, 'telegram_chat_id' => '42']);
});

function enviar(int $empresa, string $canal, string $chave, ?int $contratacao = null): void
{
    app()->call([new EnviarAlerta($empresa, $canal, $chave, $contratacao), 'handle']);
}

it('alerta uma vez por canal quando surge oportunidade compatível', function () {
    Queue::fake();
    $c = Contratacao::factory()->create();

    app(AvaliarContratacao::class)->executar($c);

    Queue::assertPushedTimes(EnviarAlerta::class, 2);
});

it('não alerta sobre encerrada, antiga, fora do perfil ou abaixo da nota', function (array $dados, array $perfil) {
    Queue::fake();
    $this->perfil->update($perfil);

    app(AvaliarContratacao::class)->executar(Contratacao::factory()->create($dados));

    Queue::assertNotPushed(EnviarAlerta::class);
})->with([
    'encerrada' => [['data_encerramento' => '2026-01-01'], []],
    'antiga' => [['data_publicacao' => '2026-01-01'], []],
    'categoria' => [['triagem_categoria' => 'saas_aluguel'], []],
    'nota' => [[], ['score_minimo_alerta' => 100]],
]);

it('não repete alerta já entregue', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    $c = Contratacao::factory()->create();
    app(AvaliarContratacao::class)->executar($c, alertar: false);

    enviar($this->empresa->id, 'telegram', "oportunidade:{$c->id}", $c->id);
    enviar($this->empresa->id, 'telegram', "oportunidade:{$c->id}", $c->id);

    Http::assertSentCount(1);
    expect(AlertaEnviado::sole()->status)->toBe('enviado');
});

it('não envia enquanto outro worker está com o mesmo alerta', function () {
    AlertaEnviado::create(['empresa_id' => $this->empresa->id, 'canal' => 'telegram', 'tipo' => 'resumo', 'chave' => 'resumo:2026-12-21', 'status' => 'enviando']);

    enviar($this->empresa->id, 'telegram', 'resumo:2026-12-21');

    Http::assertNothingSent();
});

it('falha registra o erro sem vazar o token e permite nova tentativa', function () {
    Http::fake(['*' => Http::sequence()->push(['ok' => false], 500)->push(['ok' => true])]);
    $chave = 'resumo:2026-12-21';

    expect(fn () => enviar($this->empresa->id, 'telegram', $chave))->toThrow(RuntimeException::class);
    expect(AlertaEnviado::sole())->status->toBe('falhou')->erro->not->toContain('segredo');

    enviar($this->empresa->id, 'telegram', $chave);
    expect(AlertaEnviado::sole()->status)->toBe('enviado');
});

it('envia o resumo diário mesmo sem novidades', function () {
    Mail::fake();
    Http::fake(['*' => Http::response(['ok' => true])]);

    $this->artisan('radar:resumo-diario')->assertSuccessful();

    Http::assertSent(fn (Request $r) => str_contains($r['text'], 'Nada novo hoje') && $r['chat_id'] === '42');
    expect(AlertaEnviado::where('status', 'enviado')->count())->toBe(2);
});

it('o resumo lista novas e as que continuam abertas', function () {
    $c = Contratacao::factory()->create(['objeto' => 'Portal <b>novo</b> da Câmara']);
    app(AvaliarContratacao::class)->executar($c, alertar: false);

    $m = app(Mensagens::class)->resumo($this->empresa->id);

    expect($m->texto())->toContain('Portal <b>novo</b>')->and($m->html())->toContain('Portal &lt;b&gt;novo&lt;/b&gt;');
});

it('desiste do alerta se a licitação encerrou enquanto esperava na fila', function () {
    $c = Contratacao::factory()->create();
    app(AvaliarContratacao::class)->executar($c, alertar: false);
    $c->update(['situacao_id' => Contratacao::REVOGADA]);

    enviar($this->empresa->id, 'telegram', "oportunidade:{$c->id}", $c->id);

    Http::assertNothingSent();
    expect(AlertaEnviado::count())->toBe(0);
});

it('não inclui licitação que a triagem reprovou depois da nota, e formata valores em português', function () {
    $boa = Contratacao::factory()->create(['objeto' => 'Portal da Câmara', 'valor_estimado' => 434800]);
    $reprovada = Contratacao::factory()->create(['objeto' => 'Peças de trator']);
    foreach ([$boa, $reprovada] as $c) {
        app(AvaliarContratacao::class)->executar($c, alertar: false);
    }
    $reprovada->update(['candidata' => false]);

    $texto = app(Mensagens::class)->resumo($this->empresa->id)->texto();

    expect($texto)->toContain('Portal da Câmara', '434.800,00')->not->toContain('Peças de trator');
});
