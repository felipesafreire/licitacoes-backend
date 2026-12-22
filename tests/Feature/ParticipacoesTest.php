<?php

use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Editais\Models\LeituraEdital;
use App\Modules\Empresas\Models\User;
use App\Modules\Participacoes\Application\MontarChecklist;
use App\Modules\Participacoes\Models\ChecklistItem;
use App\Modules\Participacoes\Models\DocumentoEmpresa;
use App\Modules\Participacoes\Models\Participacao;

beforeEach(function () {
    $this->user = User::factory()->admin()->create()->fresh();
    $this->actingAs($this->user);
    $this->contratacao = Contratacao::factory()->create();
    $this->rota = "/api/v1/contratacoes/{$this->contratacao->id}/participacao";
});

function leituraCom(Contratacao $c, array $tipos): void
{
    LeituraEdital::create(['contratacao_id' => $c->id, 'status' => 'ok', 'achados' => [],
        'documentos_exigidos' => array_map(fn (string $t) => ['tipo' => $t, 'trecho' => "Apresentar {$t}.", 'documento' => 'edital.pdf', 'pagina' => 7], $tipos)]);
}

it('começa a participar com o checklist do edital, completado pelo padrão da lei', function () {
    leituraCom($this->contratacao, ['fgts', 'atestado']);

    $this->getJson($this->rota)->assertOk()->assertJsonPath('data', null)->assertJsonPath('equipe.0.id', $this->user->id);
    $itens = collect($this->putJson($this->rota, ['etapa' => 'preparando'])->assertOk()->json('data.itens'))->keyBy('tipo');

    expect($itens['atestado'])->toMatchArray(['origem' => 'edital', 'trecho' => 'Apresentar atestado.', 'pagina' => 7, 'concluido' => false])
        ->and($itens['cndt']['origem'])->toBe('padrao')
        ->and($itens->where('tipo', 'fgts'))->toHaveCount(1);
    $this->getJson("/api/v1/contratacoes/{$this->contratacao->id}")->assertJsonPath('data.interesse', 'interessado');
});

it('o edital lido depois completa o checklist sem desfazer o que foi marcado', function () {
    $this->putJson($this->rota, ['etapa' => 'preparando'])->assertOk();
    ChecklistItem::where('tipo', 'fgts')->update(['concluido' => true]);
    leituraCom($this->contratacao, ['fgts', 'sicaf']);

    app(MontarChecklist::class)->completar($this->contratacao->id);
    app(MontarChecklist::class)->completar($this->contratacao->id);

    expect(ChecklistItem::where('tipo', 'sicaf')->count())->toBe(1)
        ->and(ChecklistItem::where('tipo', 'fgts')->sole())->concluido->toBeTrue()->origem->toBe('edital')->pagina->toBe(7);
});

it('compara o documento da empresa com o encerramento da licitação', function (?int $dias, string $situacao) {
    if ($dias !== null) {
        DocumentoEmpresa::create(['empresa_id' => $this->user->empresa_id, 'tipo' => 'fgts', 'validade' => today()->addDays($dias)]);
    }

    $itens = collect($this->putJson($this->rota, ['etapa' => 'preparando'])->json('data.itens'))->keyBy('tipo');

    expect($itens['fgts']['na_empresa']['situacao'])->toBe($situacao);
})->with([[null, 'ausente'], [30, 'valido'], [10, 'valido'], [9, 'vence_antes'], [0, 'vence_antes'], [-1, 'vencido']]);

it('acompanha etapa, valor e responsável, e lista pelo prazo', function () {
    $colega = User::factory()->create(['empresa_id' => $this->user->empresa_id])->fresh();
    $this->putJson($this->rota, ['etapa' => 'enviada', 'valor_proposta' => 45000.5, 'responsavel_id' => $colega->id, 'observacao' => 'Enviada pelo portal'])
        ->assertOk()->assertJsonPath('data.responsavel.nome', $colega->name);
    $antes = Contratacao::factory()->create(['data_encerramento' => now()->addDay()]);
    $this->putJson("/api/v1/contratacoes/{$antes->id}/participacao", ['etapa' => 'preparando'])->assertOk();

    $this->getJson('/api/v1/participacoes')->assertOk()
        ->assertJsonPath('data.*.licitacao.id', [$antes->id, $this->contratacao->id])
        ->assertJsonPath('data.1.valor_proposta', 45000.5)->assertJsonPath('data.0.itens_pendentes', 8);

    $this->deleteJson($this->rota)->assertNoContent();
    $this->getJson('/api/v1/participacoes')->assertJsonCount(1, 'data');
});

it('recusa etapa desconhecida e responsável de outra empresa', function () {
    $this->putJson($this->rota, ['etapa' => 'inventada'])->assertJsonValidationErrorFor('etapa');
    $this->putJson($this->rota, ['etapa' => 'preparando', 'responsavel_id' => User::factory()->create()->id])->assertJsonValidationErrorFor('responsavel_id');
    expect(Participacao::count())->toBe(0);
});

it('inclui, marca, agenda e remove itens', function () {
    $this->postJson("{$this->rota}/itens", ['descricao' => 'x'])->assertNotFound();
    $this->putJson($this->rota, ['etapa' => 'preparando']);
    $this->postJson("{$this->rota}/itens", ['descricao' => 'Procuração', 'prazo' => '2027-01-05'])->assertCreated();
    $this->postJson("{$this->rota}/itens", ['descricao' => 'Outra'])->assertCreated();
    $item = ChecklistItem::where('descricao', 'Procuração')->sole();

    $this->putJson("/api/v1/checklist/{$item->id}", ['concluido' => true])->assertNoContent();
    expect($item->refresh())->concluido->toBeTrue()->and($item->prazo->toDateString())->toBe('2027-01-05');
    $this->deleteJson("/api/v1/checklist/{$item->id}")->assertNoContent();
});

it('nada de uma empresa aparece ou muda pela outra', function () {
    $this->putJson($this->rota, ['etapa' => 'preparando']);
    $item = ChecklistItem::first();
    $documento = $this->postJson('/api/v1/documentos', ['tipo' => 'fgts', 'validade' => '2027-01-31'])->assertCreated()->json('data.id');

    $this->actingAs(User::factory()->admin()->create()->fresh());
    $this->getJson($this->rota)->assertJsonPath('data', null);
    $this->getJson('/api/v1/participacoes')->assertJsonPath('data', []);
    $this->getJson('/api/v1/documentos')->assertJsonPath('data', []);
    $this->putJson("/api/v1/checklist/{$item->id}", ['concluido' => true])->assertNotFound();
    $this->deleteJson("/api/v1/checklist/{$item->id}")->assertNotFound();
    $this->putJson("/api/v1/documentos/{$documento}", ['tipo' => 'fgts'])->assertNotFound();
    $this->deleteJson("/api/v1/documentos/{$documento}")->assertNotFound();
});

it('mantém os documentos da empresa', function () {
    $id = $this->postJson('/api/v1/documentos', ['tipo' => 'cndt', 'validade' => today()->subDay()->toDateString()])->assertCreated()->assertJsonPath('data.situacao', 'vencido')->json('data.id');
    $this->putJson("/api/v1/documentos/{$id}", ['tipo' => 'cndt', 'validade' => today()->toDateString()])->assertOk()->assertJsonPath('data.situacao', 'valido');
    $this->postJson('/api/v1/documentos', ['tipo' => 'outro'])->assertJsonValidationErrorFor('descricao');
    $this->getJson('/api/v1/documentos')->assertJsonCount(1, 'data')->assertJsonPath('tipos.0.valor', 'contrato_social');

    $this->actingAs(User::factory()->create(['empresa_id' => $this->user->empresa_id])->fresh());
    $this->getJson('/api/v1/documentos')->assertOk();
    $this->deleteJson("/api/v1/documentos/{$id}")->assertForbidden();
});
