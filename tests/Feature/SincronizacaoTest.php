<?php

use App\Modules\Contratacoes\Application\GravarContratacao;
use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Monitoramento\Application\AgendarSincronizacao;
use App\Modules\Monitoramento\Application\Jobs\EnriquecerContratacao;
use App\Modules\Monitoramento\Application\Jobs\SincronizarPagina;
use App\Modules\Monitoramento\Domain\TipoSincronizacao;
use App\Modules\Monitoramento\Models\SyncLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function compra(array $troca = []): array
{
    return array_replace_recursive(json_decode(file_get_contents(base_path('tests/Fixtures/pncp/publicacao.json')), true)['data'][0], $troca);
}

function paginaPncp(array $registros, int $total): array
{
    return ['data' => $registros, 'totalRegistros' => count($registros), 'totalPaginas' => $total, 'paginasRestantes' => 0];
}

function novoSync(array $dados = []): SyncLog
{
    return SyncLog::create(['tipo' => 'publicacao', 'data_ref' => '2026-12-16', 'modalidade_id' => 6, 'status' => SyncLog::PENDENTE, ...$dados])->fresh();
}

function rodar(SyncLog $log, int $pagina): void
{
    app()->call([new SincronizarPagina($log->id, $pagina), 'handle']);
}

it('grava a contratação com órgão, município, prazo e JSON bruto', function () {
    app(GravarContratacao::class)->executar(compra());

    $c = Contratacao::with('orgao')->sole();
    expect($c->numero_controle_pncp)->toBe('60453032000174-1-000005/2027')
        ->and($c->orgao->cnpj)->toBe('60453032000174')
        ->and($c->municipio_ibge)->toBe(3550308)
        ->and($c->data_encerramento->toDateTimeString())->toBe('2027-01-04 09:00:00')
        ->and($c->raw['processo'])->toBe('23089.030375/2026-14');
});

it('não duplica nem registra alteração quando nada mudou', function () {
    $gravar = app(GravarContratacao::class);
    $gravar->executar(compra());
    $gravar->executar(compra(['dataAtualizacaoGlobal' => '2026-12-20T10:00:00']));

    expect(Contratacao::count())->toBe(1)->and(Contratacao::sole()->alteracoes()->count())->toBe(0);
});

it('registra suspensão e mudança de prazo', function () {
    $gravar = app(GravarContratacao::class);
    $gravar->executar(compra());
    $gravar->executar(compra([
        'situacaoCompraId' => 4, 'situacaoCompraNome' => 'Suspensa',
        'dataEncerramentoProposta' => '2027-01-10T09:00:00', 'dataAtualizacaoGlobal' => '2026-12-20T10:00:00',
    ]));

    $c = Contratacao::sole();
    expect($c->situacao_id)->toBe(Contratacao::SUSPENSA)
        ->and($c->alteracoes->pluck('para', 'campo')->all())->toEqualCanonicalizing([
            'situacao_nome' => 'Suspensa', 'data_encerramento' => '2027-01-10 09:00:00',
        ]);
});

it('ignora uma versão mais antiga que chega atrasada', function () {
    $gravar = app(GravarContratacao::class);
    $gravar->executar(compra(['objetoCompra' => 'Novo', 'dataAtualizacaoGlobal' => '2026-12-20T10:00:00']));
    $gravar->executar(compra(['objetoCompra' => 'Velho', 'dataAtualizacaoGlobal' => '2026-12-19T10:00:00']));

    expect(Contratacao::sole()->objeto)->toBe('Novo');
});

it('avança uma página por job e conclui na última', function () {
    Queue::fake();
    Http::fake(['*pagina=1&*' => Http::response(paginaPncp([compra()], 2)), '*pagina=2&*' => Http::response(paginaPncp([compra(['sequencialCompra' => 6, 'numeroControlePNCP' => '60453032000174-1-000006/2027'])], 2))]);
    $log = novoSync();

    rodar($log, 1);
    expect($log->refresh())->proxima_pagina->toBe(2)->status->toBe(SyncLog::EXECUTANDO);
    Queue::assertPushed(SincronizarPagina::class, fn ($j) => $j->pagina === 2);

    rodar($log, 2);
    expect($log->refresh())->status->toBe(SyncLog::CONCLUIDO)->registros->toBe(2)->novos->toBe(2)->terminado_em->not->toBeNull();
});

it('entrega repetida do mesmo job não reprocessa a página', function () {
    Queue::fake();
    Http::fake(['*' => Http::response(paginaPncp([compra()], 3))]);
    $log = novoSync();

    rodar($log, 1);
    rodar($log, 1);

    Http::assertSentCount(1);
    Queue::assertPushedTimes(SincronizarPagina::class, 1);
});

it('retoma da página que falhou', function () {
    Queue::fake();
    $log = novoSync(['status' => SyncLog::FALHOU, 'proxima_pagina' => 3, 'erro' => 'fora do ar']);

    $this->artisan('radar:retomar')->assertSuccessful();

    Queue::assertPushed(SincronizarPagina::class, fn ($j) => $j->syncLogId === $log->id && $j->pagina === 3);
});

it('um registro defeituoso não derruba os demais e fica anotado', function () {
    Queue::fake();
    Http::fake(['*' => Http::response(paginaPncp([['numeroControlePNCP' => 'quebrado'], compra()], 1))]);
    $log = novoSync();

    rodar($log, 1);

    expect(Contratacao::count())->toBe(1)
        ->and($log->refresh())->status->toBe(SyncLog::CONCLUIDO)->erro->toContain('quebrado');
});

it('enriquece só as candidatas', function () {
    Queue::fake();
    Http::fake(['*' => Http::response(paginaPncp([
        compra(),
        compra(['sequencialCompra' => 7, 'numeroControlePNCP' => '60453032000174-1-000007/2027', 'objetoCompra' => 'Desenvolvimento de software sob medida']),
    ], 1))]);

    rodar(novoSync(), 1);

    $candidata = Contratacao::where('candidata', true)->sole();
    expect($candidata->sequencial)->toBe(7);
    Queue::assertPushedTimes(EnriquecerContratacao::class, 1);
});

it('grava itens e arquivos sem duplicar ao repetir', function () {
    Queue::fake();
    Http::fake(['*/itens*' => Http::response(file_get_contents(base_path('tests/Fixtures/pncp/itens.json'))), '*/arquivos*' => Http::response(file_get_contents(base_path('tests/Fixtures/pncp/arquivos.json')))]);
    $c = Contratacao::factory()->create();

    foreach ([1, 2] as $_) {
        app()->call([new EnriquecerContratacao($c->id), 'handle']);
    }

    $itens = count(json_decode(file_get_contents(base_path('tests/Fixtures/pncp/itens.json')), true));
    expect($c->itens()->count())->toBe($itens)->and($c->arquivos()->count())->toBeGreaterThan(0)
        ->and($c->refresh()->enriquecida_em)->not->toBeNull();
});

it('agenda uma varredura por modalidade e não repete a que está em andamento', function () {
    Queue::fake();
    $agendar = app(AgendarSincronizacao::class);
    $dia = Carbon::parse('2026-12-16');

    $agendar->executar(TipoSincronizacao::Publicacao, $dia);
    $agendar->executar(TipoSincronizacao::Publicacao, $dia);

    $esperado = count(config('radar.pncp.modalidades'));
    expect(SyncLog::count())->toBe($esperado);
    Queue::assertPushedTimes(SincronizarPagina::class, $esperado);
});

it('a carga inicial cobre de 1º de dezembro até hoje', function () {
    Queue::fake();
    $this->travelTo('2026-12-21 10:00:00');

    $this->artisan('radar:carga-inicial')->assertSuccessful();

    expect(SyncLog::distinct()->count('data_ref'))->toBe(21)
        ->and(SyncLog::min('data_ref'))->toStartWith('2026-12-01');
});

it('esperar a pausa do PNCP devolve o job à fila sem contar como falha', function () {
    Http::fake(['*' => Http::response('', 429)]);
    $log = novoSync();
    $job = (new SincronizarPagina($log->id, 1))->withFakeQueueInteractions();

    app()->call([$job, 'handle']);

    $job->assertReleased();
    $job->assertNotFailed();
    expect($job->retryUntil() > now()->addHours(23))->toBeTrue()
        ->and($log->refresh())->status->toBe(SyncLog::EXECUTANDO)->proxima_pagina->toBe(1);
});
