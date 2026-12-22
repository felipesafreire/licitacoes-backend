<?php

use App\Modules\Alertas\Application\Jobs\EnviarEmail;
use App\Modules\Alertas\Models\ConfiguracaoNotificacao;
use App\Modules\Assinaturas\Domain\StatusPagamento;
use App\Modules\Assinaturas\Models\Pagamento;
use App\Modules\Assinaturas\Models\Plano;
use App\Modules\Empresas\Models\Empresa;
use App\Modules\Empresas\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

const TOKEN_AVISO = 'token-de-teste-com-mais-de-trinta-e-dois';

function cobrancaAsaas(array $troca = []): array
{
    return [...['id' => 'pay_1', 'customer' => 'cus_1', 'subscription' => 'sub_1', 'status' => 'PENDING', 'value' => 99.9, 'dueDate' => today()->toDateString(), 'invoiceUrl' => 'https://asaas.test/i/1'], ...$troca];
}

function aviso(string $evento, array $cobranca = [], ?string $token = TOKEN_AVISO)
{
    return test()->postJson('/api/v1/webhooks/asaas', ['id' => 'evt_1', 'event' => $evento, 'payment' => cobrancaAsaas($cobranca)], ['asaas-access-token' => $token]);
}

function simularAsaas(array $antigas = []): void
{
    Http::fake([
        'asaas.test/v3/customers' => Http::response(['id' => 'cus_1']),
        'asaas.test/v3/subscriptions?*' => Http::response(['data' => $antigas]),
        'asaas.test/v3/subscriptions' => Http::response(['id' => 'sub_1']),
        'asaas.test/v3/subscriptions/sub_1/payments*' => Http::response(['data' => [cobrancaAsaas()]]),
        'asaas.test/v3/subscriptions/*' => Http::response(['deleted' => true]),
    ]);
}

beforeEach(function () {
    Queue::fake();
    config(['radar.asaas' => ['chave' => 'chave-de-teste', 'url' => 'https://asaas.test/v3', 'token_aviso' => TOKEN_AVISO]]);
    $this->plano = Plano::create(['nome' => 'Básico', 'preco' => 99.90, 'limite_usuarios' => 2, 'ativo' => true]);
    $this->empresa = Empresa::factory()->create(['acesso_ate' => today()->addDays(3)]);
    $this->admin = User::factory()->admin()->for($this->empresa)->create()->fresh();
    $this->operador = User::factory()->operador()->create()->fresh();
});

it('teste vencido bloqueia o sistema, menos a assinatura e a conta', function () {
    $this->empresa->update(['acesso_ate' => today()]);
    $this->actingAs($this->admin->fresh())->getJson('/api/v1/dashboard')->assertOk();

    $this->empresa->update(['acesso_ate' => today()->subDay()]);
    $this->actingAs($this->admin->fresh());
    $this->getJson('/api/v1/dashboard')->assertStatus(402);
    $this->getJson('/api/v1/contratacoes')->assertStatus(402);
    $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.empresa.acesso_ate', today()->subDay()->toDateString());
    $this->getJson('/api/v1/assinatura')->assertOk()->assertJsonPath('data.situacao', 'vencida')->assertJsonPath('data.planos.0.nome', 'Básico');
});

it('empresa sem prazo usa tudo, e o operador nunca fica de fora', function () {
    $this->operador->empresa->update(['acesso_ate' => today()->subYear()]);
    $this->actingAs($this->operador->fresh())->getJson('/api/v1/dashboard')->assertOk();
    $livre = User::factory()->admin()->create()->fresh();
    $this->actingAs($livre)->getJson('/api/v1/assinatura')->assertJsonPath('data.situacao', 'livre');
    $this->postJson('/api/v1/assinatura', ['plano_id' => $this->plano->id, 'documento' => '12345678000195'])->assertStatus(409);
});

it('empresa vencida deixa de receber alertas', function () {
    $config = ConfiguracaoNotificacao::daEmpresa($this->empresa->id);
    expect(ConfiguracaoNotificacao::ligadas('resumo_diario')->modelKeys())->toContain($config->id);
    $this->empresa->update(['acesso_ate' => today()->subDay()]);
    expect(ConfiguracaoNotificacao::ligadas('resumo_diario')->modelKeys())->not->toContain($config->id);
});

it('assina com a primeira cobrança no fim do teste e guarda o link de pagamento', function () {
    simularAsaas();
    $this->actingAs($this->admin)->postJson('/api/v1/assinatura', ['plano_id' => $this->plano->id, 'documento' => '12.345.678/0001-95'])
        ->assertOk()->assertJsonPath('data.recorrente', true)->assertJsonPath('data.pagamentos.0.url', 'https://asaas.test/i/1')->assertJsonPath('data.pagamentos.0.status', 'pendente');

    Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === 'https://asaas.test/v3/customers'
        && $r['cpfCnpj'] === '12345678000195' && $r['email'] === $this->admin->email && $r->hasHeader('access_token', 'chave-de-teste'));
    Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === 'https://asaas.test/v3/subscriptions'
        && $r['customer'] === 'cus_1' && $r['value'] === 99.9 && $r['cycle'] === 'MONTHLY' && $r['billingType'] === 'UNDEFINED'
        && $r['nextDueDate'] === today()->addDays(3)->toDateString());
    expect($this->empresa->fresh())->gateway_assinatura->toBe('sub_1')->plano_id->toBe($this->plano->id)
        ->and($this->empresa->fresh()->acesso_ate->toDateString())->toBe(today()->addDays(3)->toDateString());
});

it('assinar de novo encerra toda assinatura anterior antes de criar outra', function () {
    $this->empresa->update(['gateway_cliente' => 'cus_1', 'gateway_assinatura' => 'sub_velha']);
    simularAsaas([['id' => 'sub_velha'], ['id' => 'sub_perdida']]);
    $this->actingAs($this->admin->fresh())->postJson('/api/v1/assinatura', ['plano_id' => $this->plano->id])->assertOk();

    $chamadas = Http::recorded()->map(fn ($par) => $par[0]->method().' '.parse_url($par[0]->url(), PHP_URL_PATH))->values()->all();
    expect($chamadas)->toBe(['GET /v3/subscriptions', 'DELETE /v3/subscriptions/sub_velha', 'DELETE /v3/subscriptions/sub_perdida', 'POST /v3/subscriptions', 'GET /v3/subscriptions/sub_1/payments']);
});

it('mostra a recusa do Asaas e não grava assinatura', function () {
    Http::fake(['*' => Http::response(['errors' => [['code' => 'invalid_cpfCnpj', 'description' => 'O CPF/CNPJ informado é inválido.']]], 400)]);
    $this->actingAs($this->admin)->postJson('/api/v1/assinatura', ['plano_id' => $this->plano->id, 'documento' => '11111111111'])
        ->assertStatus(422)->assertJsonPath('message', 'O CPF/CNPJ informado é inválido.');
    expect($this->empresa->fresh())->gateway_assinatura->toBeNull()->plano_id->toBeNull();
});

it('Asaas fora do ar vira 502 sem repetir a criação', function () {
    Http::fake(['*' => Http::response('', 500)]);
    $this->actingAs($this->admin)->postJson('/api/v1/assinatura', ['plano_id' => $this->plano->id, 'documento' => '12345678000195'])->assertStatus(502);
    Http::assertSentCount(1);
});

it('sem chave, os planos aparecem mas ninguém assina sozinho', function () {
    config(['radar.asaas.chave' => null]);
    $this->actingAs($this->admin)->getJson('/api/v1/assinatura')->assertJsonPath('data.pagamento_online', false);
    $this->postJson('/api/v1/assinatura', ['plano_id' => $this->plano->id, 'documento' => '12345678000195'])->assertStatus(409);
    Http::assertNothingSent();
});

it('só administrador assina, e só plano ativo que comporte a equipe', function () {
    $comum = User::factory()->for($this->empresa)->create()->fresh();
    $this->actingAs($comum)->postJson('/api/v1/assinatura', ['plano_id' => $this->plano->id])->assertForbidden();
    User::factory()->for($this->empresa)->create();
    $this->actingAs($this->admin)->postJson('/api/v1/assinatura', ['plano_id' => $this->plano->id, 'documento' => '12345678000195'])->assertJsonValidationErrorFor('plano_id');
    $this->plano->update(['ativo' => false]);
    $this->postJson('/api/v1/assinatura', ['plano_id' => $this->plano->id, 'documento' => '12345678000195'])->assertJsonValidationErrorFor('plano_id');
});

it('pagamento confirmado libera um mês e cinco dias uma única vez', function () {
    $this->empresa->update(['gateway_cliente' => 'cus_1', 'gateway_assinatura' => 'sub_1']);
    aviso('PAYMENT_CONFIRMED', ['status' => 'CONFIRMED'])->assertOk()->assertJson(['received' => true]);
    $ate = today()->addMonthNoOverflow()->addDays(5)->toDateString();
    expect($this->empresa->fresh()->acesso_ate->toDateString())->toBe($ate);

    $this->travel(20)->days();
    aviso('PAYMENT_RECEIVED', ['status' => 'RECEIVED', 'dueDate' => today()->subDays(20)->toDateString()])->assertOk();
    aviso('PAYMENT_CREATED', ['status' => 'PENDING'])->assertOk();
    expect($this->empresa->fresh()->acesso_ate->toDateString())->toBe($ate)
        ->and(Pagamento::sole()->status)->toBe(StatusPagamento::Pago);
});

it('pagar com atraso conta a partir do dia do pagamento', function () {
    $this->empresa->update(['gateway_cliente' => 'cus_1', 'acesso_ate' => today()->subDays(40)]);
    aviso('PAYMENT_RECEIVED', ['status' => 'RECEIVED', 'dueDate' => today()->subDays(45)->toDateString()])->assertOk();
    expect($this->empresa->fresh()->acesso_ate->toDateString())->toBe(today()->addMonthNoOverflow()->addDays(5)->toDateString());
});

it('estorno corta o acesso, e contestação vencida devolve', function () {
    $this->empresa->update(['gateway_cliente' => 'cus_1']);
    aviso('PAYMENT_CONFIRMED', ['status' => 'CONFIRMED']);
    aviso('PAYMENT_CHARGEBACK_REQUESTED', ['status' => 'CHARGEBACK_REQUESTED'])->assertOk();
    expect($this->empresa->fresh()->acessoEmDia())->toBeFalse();
    aviso('PAYMENT_RECEIVED', ['status' => 'RECEIVED']);
    expect($this->empresa->fresh()->acessoEmDia())->toBeTrue();
    aviso('PAYMENT_REFUNDED', ['status' => 'REFUNDED']);
    expect($this->empresa->fresh()->acessoEmDia())->toBeFalse();
    aviso('PAYMENT_RECEIVED', ['status' => 'RECEIVED']);
    expect($this->empresa->fresh()->acessoEmDia())->toBeFalse();
});

it('recusa aviso sem o token e ignora cobrança que não é daqui', function () {
    aviso('PAYMENT_RECEIVED', ['status' => 'RECEIVED'], 'errado')->assertUnauthorized();
    config(['radar.asaas.token_aviso' => null]);
    aviso('PAYMENT_RECEIVED', ['status' => 'RECEIVED'], '')->assertUnauthorized();
    config(['radar.asaas.token_aviso' => TOKEN_AVISO]);

    aviso('PAYMENT_RECEIVED', ['status' => 'RECEIVED', 'customer' => 'cus_estranho'])->assertOk();
    $this->empresa->update(['gateway_cliente' => 'cus_1']);
    aviso('PAYMENT_RECEIVED', ['status' => 'RECEIVED', 'subscription' => null])->assertOk();
    $this->postJson('/api/v1/webhooks/asaas', ['event' => 'SUBSCRIPTION_CREATED'], ['asaas-access-token' => TOKEN_AVISO])->assertOk();
    expect(Pagamento::count())->toBe(0);
});

it('cancelar encerra a cobrança e mantém o acesso já pago', function () {
    $this->empresa->update(['gateway_cliente' => 'cus_1', 'gateway_assinatura' => 'sub_1', 'plano_id' => $this->plano->id]);
    simularAsaas([['id' => 'sub_1']]);
    $this->actingAs($this->admin->fresh())->deleteJson('/api/v1/assinatura')->assertOk()->assertJsonPath('data.recorrente', false);
    Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/subscriptions/sub_1'));
    expect($this->empresa->fresh()->acessoEmDia())->toBeTrue();
});

it('desativar a empresa também para a cobrança', function () {
    $this->empresa->update(['gateway_cliente' => 'cus_1', 'gateway_assinatura' => 'sub_1']);
    simularAsaas([['id' => 'sub_1']]);
    $this->actingAs($this->operador)->putJson("/api/v1/empresas/{$this->empresa->id}", ['nome' => 'X', 'ativa' => false])->assertOk();
    Http::assertSent(fn (Request $r) => $r->method() === 'DELETE');
    expect($this->empresa->fresh()->gateway_assinatura)->toBeNull();
});

it('operador define plano e prazo à mão, para quem paga por fora', function () {
    $this->actingAs($this->operador)->putJson("/api/v1/empresas/{$this->empresa->id}", ['nome' => 'X', 'ativa' => true, 'plano_id' => $this->plano->id, 'acesso_ate' => '2027-12-31'])
        ->assertOk()->assertJsonPath('data.acesso_ate', '2027-12-31')->assertJsonPath('data.plano', 'Básico');
    $this->putJson("/api/v1/empresas/{$this->empresa->id}", ['nome' => 'X', 'ativa' => true, 'plano_id' => null, 'acesso_ate' => null])->assertJsonPath('data.acesso_ate', null);
});

it('o plano limita as pessoas com acesso', function () {
    $this->empresa->update(['plano_id' => $this->plano->id]);
    $this->actingAs($this->admin->fresh());
    $id = $this->postJson('/api/v1/usuarios', pessoa())->assertCreated()->json('data.id');
    $this->postJson('/api/v1/usuarios', pessoa(['email' => 'c@x.test']))->assertJsonValidationErrorFor('ativo');
    $this->putJson("/api/v1/usuarios/{$id}", pessoa(['ativo' => false, 'senha' => null]))->assertOk();
    $this->postJson('/api/v1/usuarios', pessoa(['email' => 'c@x.test']))->assertCreated();
    $this->putJson("/api/v1/usuarios/{$id}", pessoa(['ativo' => true, 'senha' => null]))->assertJsonValidationErrorFor('ativo');
});

it('operador cuida de planos e do cadastro; administrador comum não', function () {
    $this->actingAs($this->admin)->getJson('/api/v1/planos')->assertForbidden();
    $this->putJson('/api/v1/configuracoes/comercial', [])->assertForbidden();

    $this->actingAs($this->operador);
    $id = $this->postJson('/api/v1/planos', ['nome' => 'Equipe', 'preco' => 199, 'limite_usuarios' => null, 'ativo' => true])->assertCreated()->json('data.id');
    $this->putJson("/api/v1/planos/{$id}", ['nome' => 'Equipe', 'preco' => 249.5, 'limite_usuarios' => 10, 'ativo' => false])->assertOk()->assertJsonPath('data.preco', 249.5);
    $this->postJson('/api/v1/planos', ['nome' => 'Equipe', 'preco' => 0, 'ativo' => true])->assertJsonValidationErrors(['nome', 'preco']);
    // Abrir o cadastro sem termos deixaria o aceite sem objeto.
    $this->putJson('/api/v1/configuracoes/comercial', ['cadastro_aberto' => true, 'dias_teste' => 7, 'url_termos' => null])->assertJsonValidationErrorFor('url_termos');
    $this->putJson('/api/v1/configuracoes/comercial', ['cadastro_aberto' => true, 'dias_teste' => 7, 'url_termos' => 'https://x.test/termos'])->assertOk()->assertJsonPath('data.dias_teste', 7);
});

it('a conferência diária recupera pagamento cujo aviso se perdeu e avisa quem vence em três dias', function () {
    $this->empresa->update(['gateway_cliente' => 'cus_1', 'gateway_assinatura' => 'sub_1', 'acesso_ate' => today()->subDay()]);
    $vence = User::factory()->admin()->for(Empresa::factory()->create(['acesso_ate' => today()->addDays(3)]))->create();
    Http::fake(['*' => Http::response(['data' => [cobrancaAsaas(['status' => 'RECEIVED'])]])]);

    $this->artisan('radar:conferir-assinaturas')->assertSuccessful();

    expect($this->empresa->fresh()->acessoEmDia())->toBeTrue();
    Queue::assertPushed(EnviarEmail::class, 1);
    Queue::assertPushed(EnviarEmail::class, fn (EnviarEmail $j) => $j->para === $vence->email);
});
