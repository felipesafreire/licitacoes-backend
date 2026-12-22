<?php

use App\Modules\Empresas\Models\User;
use App\Modules\PerfisDeBusca\Application\RecalcularScores;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->withHeader('Origin', 'http://localhost:8080');
    $this->user = User::factory()->create(['email' => 'ana@empresa.test', 'password' => 'segredo-forte-1'])->fresh();
});

it('entra com credenciais válidas e devolve o usuário', function () {
    $this->postJson('/api/v1/auth/login', ['email' => 'ana@empresa.test', 'password' => 'segredo-forte-1'])
        ->assertOk()
        ->assertJsonPath('data.email', 'ana@empresa.test')
        ->assertJsonMissingPath('data.password');

    $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.empresa.id', $this->user->empresa_id);
});

it('recusa senha errada com a mesma mensagem de e-mail inexistente', function () {
    $senha = $this->postJson('/api/v1/auth/login', ['email' => 'ana@empresa.test', 'password' => 'errada'])->assertStatus(422);
    $email = $this->postJson('/api/v1/auth/login', ['email' => 'nao@existe.test', 'password' => 'errada'])->assertStatus(422);

    expect($senha->json('message'))->toBe($email->json('message'));
});

it('bloqueia a sexta tentativa no mesmo minuto', function () {
    foreach (range(1, 5) as $_) {
        $this->postJson('/api/v1/auth/login', ['email' => 'ana@empresa.test', 'password' => 'errada'])->assertStatus(422);
    }
    $this->postJson('/api/v1/auth/login', ['email' => 'ana@empresa.test', 'password' => 'segredo-forte-1'])->assertStatus(429);
});

it('exige sessão para consultar o usuário', function () {
    $this->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('usa o IP do visitante, não o que ele declara, para limitar tentativas', function () {
    Route::get('/api/ip', fn (Request $r) => $r->ip());

    $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.4', 'HTTP_X_FORWARDED_FOR' => '9.9.9.9, 203.0.113.7, 172.18.0.1'])
        ->get('/api/ip')->assertContent('203.0.113.7');
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.8', 'HTTP_X_FORWARDED_FOR' => '9.9.9.9'])
        ->get('/api/ip')->assertContent('203.0.113.8');
});

it('encerra a sessão', function () {
    $this->actingAs($this->user, 'web')->postJson('/api/v1/auth/logout')->assertNoContent();
    $this->assertGuest('web');
});

it('cria o administrador pelo comando e calcula as notas da empresa nova', function () {
    Queue::fake();
    $this->artisan('radar:criar-admin', ['email' => 'chefe@empresa.test'])
        ->expectsQuestion('Senha (mínimo 12 caracteres)', 'uma-senha-bem-longa')
        ->assertSuccessful();

    $admin = User::where('email', 'chefe@empresa.test')->firstOrFail();
    expect($admin->admin)->toBeTrue()->and($admin->empresa)->not->toBeNull();
    Queue::assertPushed(RecalcularScores::class);
});
