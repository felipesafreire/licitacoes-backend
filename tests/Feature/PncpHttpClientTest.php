<?php

use App\Modules\Monitoramento\Domain\ChaveCompra;
use App\Modules\Monitoramento\Domain\Consulta;
use App\Modules\Monitoramento\Domain\FontePncp;
use App\Modules\Monitoramento\Domain\PncpIndisponivel;
use App\Modules\Monitoramento\Domain\PncpRequisicaoInvalida;
use App\Modules\Monitoramento\Domain\PncpRespostaInvalida;
use App\Modules\Monitoramento\Domain\TipoSincronizacao;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

function consultaPublicacao(int $pagina = 1): Consulta
{
    return new Consulta(TipoSincronizacao::Publicacao, Carbon::parse('2026-12-16'), 8, $pagina);
}

it('envia os parâmetros exigidos e lê a página', function () {
    Http::fake(['*/contratacoes/publicacao*' => Http::response(file_get_contents(base_path('tests/Fixtures/pncp/publicacao.json')))]);

    $pagina = app(FontePncp::class)->consultar(consultaPublicacao(3));

    expect($pagina->registros)->toHaveCount(2)->and($pagina->totalPaginas)->toBe(1);
    Http::assertSent(fn (Request $r) => $r['dataInicial'] === '20261216' && $r['dataFinal'] === '20261216'
        && $r['codigoModalidadeContratacao'] == 8 && $r['pagina'] == 3 && $r['tamanhoPagina'] == 50);
});

it('consulta propostas abertas sem data inicial nem modalidade', function () {
    Http::fake(['*/contratacoes/proposta*' => Http::response(status: 204)]);

    app(FontePncp::class)->consultar(new Consulta(TipoSincronizacao::Proposta, Carbon::parse('2027-01-20'), null, 1));

    Http::assertSent(fn (Request $r) => $r['dataFinal'] === '20270120'
        && ! isset($r->data()['dataInicial']) && ! isset($r->data()['codigoModalidadeContratacao']));
});

it('trata 204 como página vazia', function () {
    Http::fake(['*' => Http::response(status: 204)]);

    expect(app(FontePncp::class)->consultar(consultaPublicacao()))
        ->registros->toBe([])->totalPaginas->toBe(0);
});

it('sinaliza indisponibilidade temporária', function (int $status) {
    Http::fake(['*' => Http::response('erro', $status)]);
    app(FontePncp::class)->consultar(consultaPublicacao());
})->with([429, 500, 503])->throws(PncpIndisponivel::class);

it('sinaliza indisponibilidade quando a conexão cai', function () {
    Http::fake(['*' => Http::failedConnection()]);
    app(FontePncp::class)->consultar(consultaPublicacao());
})->throws(PncpIndisponivel::class);

it('depois de um 429 não chama a API até a pausa terminar', function () {
    Http::fake(['*' => Http::response('', 429)]);
    rescue(fn () => app(FontePncp::class)->consultar(consultaPublicacao()), report: false);
    rescue(fn () => app(FontePncp::class)->consultar(consultaPublicacao()), report: false);
    Http::assertSentCount(1);

    $this->travel(31)->seconds();
    rescue(fn () => app(FontePncp::class)->consultar(consultaPublicacao()), report: false);
    Http::assertSentCount(2);
});

it('não trata requisição inválida como temporária', function () {
    Http::fake(['*' => Http::response(['message' => 'Data inválida'], 400)]);
    app(FontePncp::class)->consultar(consultaPublicacao());
})->throws(PncpRequisicaoInvalida::class, 'Data inválida');

it('recusa corpo fora do formato', function (string $corpo) {
    Http::fake(['*' => Http::response($corpo)]);
    app(FontePncp::class)->consultar(consultaPublicacao());
})->with(['<html>manutenção</html>', '{"data":"x"}', '{}'])->throws(PncpRespostaInvalida::class);

it('busca itens em todas as páginas e arquivos', function () {
    $item = json_decode(file_get_contents(base_path('tests/Fixtures/pncp/itens.json')), true)[0];
    Http::fake([
        '*/itens?pagina=1*' => Http::response(array_fill(0, 500, $item)),
        '*/itens?pagina=2*' => Http::response([$item]),
        '*/arquivos*' => Http::response(file_get_contents(base_path('tests/Fixtures/pncp/arquivos.json'))),
    ]);
    $chave = new ChaveCompra('60453032000174', 2027, 5);

    expect(app(FontePncp::class)->itens($chave))->toHaveCount(501)
        ->and(app(FontePncp::class)->arquivos($chave)[0]['tipoDocumentoNome'])->toBe('Edital');
});

it('espera o intervalo entre duas requisições', function () {
    Http::fake(['*' => Http::response(status: 204)]);

    app(FontePncp::class)->consultar(consultaPublicacao(1));
    Sleep::assertNeverSlept();
    app(FontePncp::class)->consultar(consultaPublicacao(2));

    Sleep::assertSlept(fn ($d) => $d->totalMilliseconds > 1500 && $d->totalMilliseconds <= 2000);
});
