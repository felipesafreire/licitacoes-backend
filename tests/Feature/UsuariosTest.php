<?php

use App\Modules\Empresas\Models\Empresa;
use App\Modules\Empresas\Models\User;
use App\Modules\PerfisDeBusca\Application\RecalcularScores;
use App\Modules\PerfisDeBusca\Models\PerfilBusca;
use Illuminate\Support\Facades\Queue;

function pessoa(array $troca = []): array
{
    return [...['nome' => 'Bia', 'email' => 'bia@empresa.test', 'senha' => 'senha-bem-longa', 'admin' => false, 'ativo' => true], ...$troca];
}

/** Login de verdade, com a origem que o Sanctum reconhece como o próprio site. */
function entrar(string $email, string $senha)
{
    app('auth')->forgetGuards();

    return test()->withHeader('Origin', 'http://localhost:8080')->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $senha]);
}

beforeEach(function () {
    $this->admin = User::factory()->operador()->create()->fresh();
});

it('administrador cadastra e edita pessoas da própria empresa', function () {
    $this->actingAs($this->admin);
    $id = $this->postJson('/api/v1/usuarios', pessoa())->assertCreated()->assertJsonMissingPath('data.password')->json('data.id');

    expect(User::find($id))->empresa_id->toBe($this->admin->empresa_id)->operador->toBeFalse();
    $this->putJson("/api/v1/usuarios/{$id}", pessoa(['nome' => 'Beatriz', 'senha' => null]))->assertOk()->assertJsonPath('data.nome', 'Beatriz');
    entrar('bia@empresa.test', 'senha-bem-longa')->assertOk();
});

it('recusa senha curta, e-mail repetido e pessoa de outra empresa', function () {
    $this->actingAs($this->admin);
    $this->postJson('/api/v1/usuarios', pessoa(['senha' => 'curta']))->assertJsonValidationErrorFor('senha');
    $this->postJson('/api/v1/usuarios', pessoa(['email' => $this->admin->email]))->assertJsonValidationErrorFor('email');
    $outra = User::factory()->create();
    $this->putJson("/api/v1/usuarios/{$outra->id}", pessoa())->assertNotFound();
    $this->getJson('/api/v1/usuarios')->assertJsonCount(1, 'data');
});

it('ninguém ganha acesso de operador pela tela', function () {
    $this->actingAs($this->admin);
    $id = $this->postJson('/api/v1/usuarios', pessoa(['operador' => true, 'admin' => true]))->json('data.id');

    expect(User::find($id)->operador)->toBeFalse();
});

it('administrador não tira o próprio acesso', function (array $troca) {
    $this->actingAs($this->admin)->putJson("/api/v1/usuarios/{$this->admin->id}", pessoa(['admin' => true, ...$troca]))->assertJsonValidationErrorFor('admin');
})->with([[['admin' => false]], [['ativo' => false]]]);

it('usuário comum não vê nem cadastra pessoas', function () {
    $this->actingAs(User::factory()->create()->fresh());
    $this->getJson('/api/v1/usuarios')->assertForbidden();
    $this->postJson('/api/v1/usuarios', pessoa())->assertForbidden();
});

it('desativar pessoa ou empresa encerra a sessão aberta e impede novo login', function (string $alvo) {
    $user = User::factory()->create()->fresh();
    entrar($user->email, 'senha-de-teste-1')->assertOk();
    $this->getJson('/api/v1/auth/me')->assertOk();

    $alvo === 'pessoa' ? $user->forceFill(['ativo' => false])->save() : $user->empresa->update(['ativa' => false]);
    app('auth')->forgetGuards();

    $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    entrar($user->email, 'senha-de-teste-1')->assertStatus(422);
})->with(['pessoa', 'empresa']);

it('troca a própria senha e continua na sessão', function () {
    $user = User::factory()->create()->fresh();
    entrar($user->email, 'senha-de-teste-1')->assertOk();

    $this->putJson('/api/v1/conta/senha', ['senha_atual' => 'errada', 'senha' => 'outra-senha-longa'])->assertJsonValidationErrorFor('senha_atual');
    $this->putJson('/api/v1/conta/senha', ['senha_atual' => 'senha-de-teste-1', 'senha' => 'outra-senha-longa'])->assertNoContent();
    app('auth')->forgetGuards();
    $this->getJson('/api/v1/auth/me')->assertOk();

    // Troca feita em outro lugar: esta sessão deixa de valer.
    $user->refresh()->forceFill(['password' => 'mudou-de-novo-aqui'])->save();
    app('auth')->forgetGuards();
    $this->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('operador cadastra empresa pronta para uso, sem poder de operador', function () {
    Queue::fake();
    $this->actingAs($this->admin);
    $id = $this->postJson('/api/v1/empresas', ['nome' => 'Cliente Um', 'admin_nome' => 'Caio', 'admin_email' => 'caio@cliente.test', 'admin_senha' => 'senha-bem-longa'])
        ->assertCreated()->assertJsonPath('data.usuarios', 1)->json('data.id');

    expect(PerfilBusca::where('empresa_id', $id)->exists())->toBeTrue()
        ->and(User::where('email', 'caio@cliente.test')->sole())->admin->toBeTrue()->operador->toBeFalse()->empresa_id->toBe($id);
    Queue::assertPushed(RecalcularScores::class);

    $this->putJson("/api/v1/empresas/{$id}", ['nome' => 'Cliente Um', 'ativa' => false])->assertOk()->assertJsonPath('data.ativa', false);
    $this->putJson("/api/v1/empresas/{$this->admin->empresa_id}", ['nome' => 'Minha', 'ativa' => false])->assertJsonValidationErrorFor('ativa');
    $this->postJson('/api/v1/empresas', ['nome' => 'Cliente Um'])->assertJsonValidationErrors(['nome', 'admin_email', 'admin_senha']);
    expect(Empresa::count())->toBe(2);
});
