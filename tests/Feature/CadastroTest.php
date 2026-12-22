<?php

use App\Modules\Alertas\Application\Jobs\EnviarEmail;
use App\Modules\Alertas\Models\ConfiguracaoNotificacao;
use App\Modules\Assinaturas\Models\ConfiguracaoComercial;
use App\Modules\Empresas\Models\Empresa;
use App\Modules\Empresas\Models\User;
use App\Modules\PerfisDeBusca\Models\PerfilBusca;
use Illuminate\Support\Facades\Queue;

const CADASTRO = ['empresa' => 'Softhouse Nova', 'nome' => 'Duda', 'email' => 'duda@nova.test', 'senha' => 'senha-bem-longa', 'aceite' => true];

/** Extrai do e-mail enfileirado o parâmetro do link, como faria quem clica nele. */
function parametroDoEmail(string $nome): string
{
    $link = Queue::pushed(EnviarEmail::class)->last()->mensagem->secoes[0]['itens'][0]['link'];
    parse_str((string) parse_url($link, PHP_URL_QUERY), $parametros);

    return $parametros[$nome];
}

beforeEach(function () {
    Queue::fake();
    $this->withHeader('Origin', 'http://localhost:8080');
    ConfiguracaoComercial::atual()->update(['cadastro_aberto' => true, 'dias_teste' => 10, 'url_termos' => 'https://radar.test/termos']);
});

it('cadastro nasce fechado e recusa pedidos', function () {
    ConfiguracaoComercial::query()->delete();

    $this->getJson('/api/v1/cadastro')->assertOk()->assertJsonPath('data.aberto', false)->assertJsonPath('data.planos', []);
    $this->postJson('/api/v1/cadastro', CADASTRO)->assertForbidden();
    Queue::assertNothingPushed();
});

it('a empresa só existe depois que o e-mail é confirmado', function () {
    $this->postJson('/api/v1/cadastro', CADASTRO)->assertAccepted();
    expect(Empresa::count())->toBe(0);
    $token = parametroDoEmail('token');

    $this->postJson('/api/v1/cadastro/confirmar', ['token' => $token])->assertCreated();

    $user = User::where('email', 'duda@nova.test')->sole();
    expect($user)->admin->toBeTrue()->operador->toBeFalse()->termos_aceitos_em->not->toBeNull()
        ->and($user->empresa->acesso_ate->toDateString())->toBe(today()->addDays(10)->toDateString())
        ->and(PerfilBusca::where('empresa_id', $user->empresa_id)->exists())->toBeTrue()
        ->and(ConfiguracaoNotificacao::daEmpresa($user->empresa_id))->email_ativo->toBeTrue()->emails->toBe(['duda@nova.test']);
    $this->postJson('/api/v1/auth/login', ['email' => 'duda@nova.test', 'password' => 'senha-bem-longa'])->assertOk();

    // O link vale uma vez.
    $this->postJson('/api/v1/cadastro/confirmar', ['token' => $token])->assertStatus(410);
    expect(Empresa::count())->toBe(1);
});

it('não revela que um e-mail já tem conta', function () {
    User::factory()->create(['email' => 'duda@nova.test']);
    $novo = $this->postJson('/api/v1/cadastro', [...CADASTRO, 'email' => 'outra@nova.test'])->assertAccepted()->json();
    $repetido = $this->postJson('/api/v1/cadastro', CADASTRO)->assertAccepted()->json();

    expect($repetido)->toBe($novo)
        ->and(Queue::pushed(EnviarEmail::class)->last()->mensagem->secoes[0]['itens'][0]['link'])->toContain('/esqueci');
});

it('dois pedidos com o mesmo e-mail criam uma conta só', function () {
    $this->postJson('/api/v1/cadastro', CADASTRO);
    $primeiro = parametroDoEmail('token');
    $this->postJson('/api/v1/cadastro', CADASTRO);
    $this->postJson('/api/v1/cadastro/confirmar', ['token' => parametroDoEmail('token')])->assertCreated();

    $this->postJson('/api/v1/cadastro/confirmar', ['token' => $primeiro])->assertStatus(410);
    expect(Empresa::count())->toBe(1);
});

it('exige senha longa e aceite dos termos', function () {
    $this->postJson('/api/v1/cadastro', [...CADASTRO, 'senha' => 'curta', 'aceite' => false])->assertJsonValidationErrors(['senha', 'aceite']);
});

it('recupera a senha por e-mail e encerra as sessões antigas', function () {
    $user = User::factory()->create()->fresh();
    entrar($user->email, 'senha-de-teste-1')->assertOk();

    $this->postJson('/api/v1/senha/esqueci', ['email' => $user->email])->assertAccepted();
    $token = parametroDoEmail('token');
    expect(parametroDoEmail('email'))->toBe($user->email);
    $this->postJson('/api/v1/senha/redefinir', ['email' => $user->email, 'token' => 'errado', 'senha' => 'senha-nova-longa'])->assertStatus(422);
    $this->postJson('/api/v1/senha/redefinir', ['email' => $user->email, 'token' => $token, 'senha' => 'senha-nova-longa'])->assertNoContent();

    app('auth')->forgetGuards();
    $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    entrar($user->email, 'senha-nova-longa')->assertOk();
    $this->postJson('/api/v1/senha/redefinir', ['email' => $user->email, 'token' => $token, 'senha' => 'mais-uma-senha-longa'])->assertStatus(422);
});

it('recuperar senha responde igual para e-mail desconhecido ou sem acesso, sem enviar nada', function () {
    $semAcesso = User::factory()->create();
    $semAcesso->forceFill(['ativo' => false])->save();

    $this->postJson('/api/v1/senha/esqueci', ['email' => 'ninguem@x.test'])->assertAccepted();
    $this->postJson('/api/v1/senha/esqueci', ['email' => $semAcesso->email])->assertAccepted();
    Queue::assertNothingPushed();
});

it('limita pedidos seguidos', function () {
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/senha/esqueci', ['email' => "p{$i}@x.test"])->assertAccepted();
    }
    $this->postJson('/api/v1/senha/esqueci', ['email' => 'p6@x.test'])->assertTooManyRequests();
});
