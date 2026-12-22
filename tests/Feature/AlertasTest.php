<?php

use App\Modules\Alertas\Application\Jobs\EnviarAlerta;
use App\Modules\Alertas\Application\Mensagens;
use App\Modules\Alertas\Domain\FalhaNoEnvio;
use App\Modules\Alertas\Models\AlertaEnviado;
use App\Modules\Alertas\Models\ConfiguracaoNotificacao;
use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Empresas\Models\Empresa;
use App\Modules\Participacoes\Models\DocumentoEmpresa;
use App\Modules\Participacoes\Models\Participacao;
use App\Modules\PerfisDeBusca\Application\AvaliarContratacao;
use App\Modules\PerfisDeBusca\Models\PerfilBusca;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Mailer\Exception\TransportException;

/** @return list<string> corpo de cada e-mail entregue */
function emails(): array
{
    return app('mailer')->getSymfonyTransport()->messages()->map(fn ($m) => $m->getOriginalMessage()->getHtmlBody())->all();
}

beforeEach(function () {
    $this->empresa = Empresa::factory()->create();
    $this->perfil = PerfilBusca::daEmpresa($this->empresa->id);
    $this->config = ConfiguracaoNotificacao::daEmpresa($this->empresa->id);
    $this->config->update(['email_ativo' => true, 'emails' => ['ana@empresa.test']]);
});

function enviar(int $empresa, string $canal, string $chave, ?int $contratacao = null): void
{
    app()->call([new EnviarAlerta($empresa, $canal, $chave, $contratacao), 'handle']);
}

it('alerta uma vez por canal quando surge oportunidade compatível', function () {
    Queue::fake();
    $c = Contratacao::factory()->create();

    app(AvaliarContratacao::class)->executar($c);

    Queue::assertPushedTimes(EnviarAlerta::class, 1);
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
    $c = Contratacao::factory()->create();
    app(AvaliarContratacao::class)->executar($c, alertar: false);

    enviar($this->empresa->id, 'email', "oportunidade:{$c->id}", $c->id);
    enviar($this->empresa->id, 'email', "oportunidade:{$c->id}", $c->id);

    expect(emails())->toHaveCount(1)->and(AlertaEnviado::sole()->status)->toBe('enviado');
});

it('não envia enquanto outro worker está com o mesmo alerta', function () {
    AlertaEnviado::create(['empresa_id' => $this->empresa->id, 'canal' => 'email', 'tipo' => 'resumo', 'chave' => 'resumo:2026-12-21', 'status' => 'enviando']);

    enviar($this->empresa->id, 'email', 'resumo:2026-12-21');

    expect(emails())->toBe([]);
});

it('falha registra o erro sem vazar detalhes do servidor e permite nova tentativa', function () {
    $chave = 'resumo:2026-12-21';
    $real = Mail::getFacadeRoot();
    Mail::shouldReceive('html')->once()->andThrow(new TransportException('smtp://usuario:segredo@servidor'));

    expect(fn () => enviar($this->empresa->id, 'email', $chave))->toThrow(FalhaNoEnvio::class);
    expect(AlertaEnviado::sole())->status->toBe('falhou')->erro->not->toContain('segredo');

    Mail::swap($real);
    enviar($this->empresa->id, 'email', $chave);
    expect(AlertaEnviado::sole()->status)->toBe('enviado')->and(emails())->toHaveCount(1);
});

it('envia o resumo diário mesmo sem novidades', function () {
    $this->artisan('radar:resumo-diario')->assertSuccessful();

    expect(emails())->toHaveCount(1)->and(emails()[0])->toContain('Nada novo hoje')
        ->and(AlertaEnviado::sole())->status->toBe('enviado')->tipo->toBe('resumo');
});

it('empresa inativa não recebe nada', function () {
    $this->empresa->update(['ativa' => false]);
    Queue::fake();

    $this->artisan('radar:resumo-diario')->assertSuccessful();
    app(AvaliarContratacao::class)->executar(Contratacao::factory()->create());

    Queue::assertNothingPushed();
});

it('o resumo lista novas e as que continuam abertas', function () {
    $c = Contratacao::factory()->create(['objeto' => 'Portal <b>novo</b> da Câmara']);
    app(AvaliarContratacao::class)->executar($c, alertar: false);

    $m = app(Mensagens::class)->resumo($this->empresa->id);

    expect($m->html())->toContain('Portal &lt;b&gt;novo&lt;/b&gt;');
});

it('desiste do alerta se a licitação encerrou enquanto esperava na fila', function () {
    $c = Contratacao::factory()->create();
    app(AvaliarContratacao::class)->executar($c, alertar: false);
    $c->update(['situacao_id' => Contratacao::REVOGADA]);

    enviar($this->empresa->id, 'email', "oportunidade:{$c->id}", $c->id);

    expect(emails())->toBe([])->and(AlertaEnviado::count())->toBe(0);
});

it('não inclui licitação que a triagem reprovou depois da nota, e formata valores em português', function () {
    $boa = Contratacao::factory()->create(['objeto' => 'Portal da Câmara', 'valor_estimado' => 434800]);
    $reprovada = Contratacao::factory()->create(['objeto' => 'Peças de trator']);
    foreach ([$boa, $reprovada] as $c) {
        app(AvaliarContratacao::class)->executar($c, alertar: false);
    }
    $reprovada->update(['candidata' => false]);

    $texto = app(Mensagens::class)->resumo($this->empresa->id)->html();

    expect($texto)->toContain('Portal da Câmara', '434.800,00')->not->toContain('Peças de trator');
});

describe('lembretes', function () {
    it('reúne proposta que fecha logo, item com data e documento vencendo', function () {
        $c = Contratacao::factory()->create(['objeto' => 'Portal da Câmara', 'data_encerramento' => now()->addDays(3)]);
        $p = Participacao::create(['empresa_id' => $this->empresa->id, 'contratacao_id' => $c->id, 'etapa' => 'preparando']);
        $p->itens()->create(['tipo' => 'outro', 'descricao' => 'Assinar procuração', 'origem' => 'manual', 'prazo' => today()->addDay()]);
        DocumentoEmpresa::create(['empresa_id' => $this->empresa->id, 'tipo' => 'fgts', 'validade' => today()->addDays(5)]);
        DocumentoEmpresa::create(['empresa_id' => Empresa::factory()->create()->id, 'tipo' => 'cndt', 'validade' => today()->addDays(5)]);

        $this->artisan('radar:lembretes')->assertSuccessful();

        expect(emails())->toHaveCount(1)->and(emails()[0])
            ->toContain('Portal da Câmara', '1 item pendente', 'Assinar procuração', 'FGTS', 'vence em')->not->toContain('CNDT');
    });

    it('fica em silêncio quando não há prazo próximo', function () {
        $c = Contratacao::factory()->create(['data_encerramento' => now()->addDays(3)]);
        Participacao::create(['empresa_id' => $this->empresa->id, 'contratacao_id' => $c->id, 'etapa' => 'enviada']);
        DocumentoEmpresa::create(['empresa_id' => $this->empresa->id, 'tipo' => 'fgts', 'validade' => today()->addDays(60)]);

        $this->artisan('radar:lembretes')->assertSuccessful();

        expect(emails())->toBe([])->and(AlertaEnviado::count())->toBe(0);
    });
});
