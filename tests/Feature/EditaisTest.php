<?php

use App\Modules\Contratacoes\Models\Arquivo;
use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Editais\Application\Jobs\LerEdital;
use App\Modules\Editais\Domain\ArquivoIlegivel;
use App\Modules\Editais\Infrastructure\ExtratorDeTexto;
use App\Modules\Editais\Models\LeituraEdital;
use App\Modules\Empresas\Models\User;
use App\Modules\Monitoramento\Application\Jobs\EnriquecerContratacao;
use App\Modules\Monitoramento\Domain\PncpIndisponivel;
use App\Modules\Participacoes\Models\Participacao;
use App\Modules\PerfisDeBusca\Models\Avaliacao;
use App\Modules\PerfisDeBusca\Models\PerfilBusca;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

function edital(string $nome): string
{
    return base_path("tests/Fixtures/editais/{$nome}");
}

function empacotar(array $entradas): string
{
    $caminho = tempnam(sys_get_temp_dir(), 'zip');
    $zip = new ZipArchive;
    $zip->open($caminho, ZipArchive::OVERWRITE);
    foreach ($entradas as $nome => $conteudo) {
        $zip->addFromString($nome, $conteudo);
    }
    $zip->close();

    return $caminho;
}

function temporario(string $conteudo): string
{
    $caminho = tempnam(sys_get_temp_dir(), 'doc');
    file_put_contents($caminho, $conteudo);

    return $caminho;
}

function ler(Contratacao $c): void
{
    app()->call([new LerEdital($c->id), 'handle']);
}

beforeEach(function () {
    Storage::fake('local');
    $this->user = User::factory()->create()->fresh();
    $this->perfil = PerfilBusca::daEmpresa($this->user->empresa_id);
    $this->contratacao = Contratacao::factory()->create();
    $this->arquivo = Arquivo::create(['contratacao_id' => $this->contratacao->id, 'sequencial' => 1, 'titulo' => 'Edital', 'tipo' => 'Edital', 'url' => 'https://pncp.gov.br/pncp-api/v1/arquivos/1', 'raw' => ['v' => 1]]);
});

describe('extração', function () {
    it('separa as páginas do PDF', function () {
        [$d] = (new ExtratorDeTexto)->extrair(edital('edital.pdf'), 'edital.pdf');

        expect($d->paginas)->toHaveCount(2)->and($d->paginas[1])->toContain('capacidade técnica')->and($d->paginasOcr)->toBe(0);
    });

    it('usa OCR na página digitalizada', function () {
        [$d] = (new ExtratorDeTexto)->extrair(edital('digitalizado.pdf'), 'd.pdf');

        expect($d->paginasOcr)->toBe(1)->and($d->paginas[0])->toContain('atestado', 'capacidade técnica');
    });

    it('avisa quantas páginas ficaram de fora do limite de OCR', function () {
        config(['radar.editais.max_paginas_ocr' => 0]);

        (new ExtratorDeTexto)->extrair(edital('digitalizado.pdf'), 'd.pdf');
    })->throws(ArquivoIlegivel::class);

    it('lê DOCX, ODT e RTF sem interpretar o XML', function (string $caminho) {
        [$d] = (new ExtratorDeTexto)->extrair($caminho, 'doc');

        expect($d->paginas[0])->toContain('Prova & conceito é exigida')->and($d->paginado)->toBeFalse();
    })->with([
        'docx' => fn () => empacotar(['word/document.xml' => '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><w:document><w:p><w:t>Prova &amp; conceito</w:t><w:t xml:space="preserve"> é exigida</w:t></w:p></w:document>']),
        'odt' => fn () => empacotar(['content.xml' => '<office><text:p>Prova &amp; conceito é exigida</text:p></office>']),
        'rtf' => fn () => temporario('{\rtf1\ansi\ansicpg1252 Prova & conceito \\\'e9 exigida.\par}'),
    ]);

    it('abre o ZIP, aproveita o que dá e ignora o resto', function () {
        $zip = empacotar(['../../fora/EDITAL.pdf' => file_get_contents(edital('edital.pdf')), 'planilha.xlsx' => 'x', 'anexo quebrado.pdf' => 'isto não é PDF']);

        $documentos = (new ExtratorDeTexto)->extrair($zip, 'tudo.zip');

        expect($documentos)->toHaveCount(1)->and($documentos[0]->nome)->toBe('EDITAL.pdf');
    });

    it('recusa entrada maior que o limite, mesmo compactada em poucos bytes', function () {
        config(['radar.editais.max_bytes' => 1000]);

        (new ExtratorDeTexto)->extrair(empacotar(['word/document.xml' => str_repeat('a', 5000)]), 'bomba.docx');
    })->throws(ArquivoIlegivel::class, 'grande demais');

    it('recusa formato desconhecido e PDF quebrado', function (string $conteudo) {
        (new ExtratorDeTexto)->extrair(temporario($conteudo), 'x');
    })->with(['executável' => 'MZ....', 'PDF cortado' => '%PDF-1.4 lixo', 'vazio' => ''])->throws(ArquivoIlegivel::class);

    it('não deixa arquivos temporários para trás', function () {
        $antes = glob(storage_path('framework/cache/edital-*'));
        (new ExtratorDeTexto)->extrair(edital('digitalizado.pdf'), 'd.pdf');

        expect(glob(storage_path('framework/cache/edital-*')))->toBe($antes);
    });
});

describe('leitura', function () {
    it('baixa, guarda, detecta com página e refaz a nota', function () {
        Http::fake(['pncp.gov.br/*' => Http::response(file_get_contents(edital('edital.pdf')), 200, ['Content-Disposition' => 'attachment; filename="Edital+01%2F2026.pdf"'])]);

        ler($this->contratacao);

        $this->arquivo->refresh();
        expect($this->arquivo)->leitura->toBe('lido')->sha256->toBe(hash_file('sha256', edital('edital.pdf')))
            ->and(Storage::disk('local')->exists($this->arquivo->caminho))->toBeTrue()
            ->and($this->arquivo->documentos()->sole()->nome)->toBe('2026.pdf')
            ->and(Avaliacao::count())->toBe(1);

        $this->actingAs($this->user);
        $r = $this->getJson("/api/v1/contratacoes/{$this->contratacao->id}")->assertOk()
            ->assertJsonPath('data.leitura.status', 'ok')
            ->assertJsonPath('data.exigencias.atestado', 'sim')
            ->assertJsonPath('data.arquivos.0.leitura', 'lido')
            ->assertJsonMissingPath('data.arquivos.0.documentos.0.paginas');
        expect(collect($r->json('data.exigencias_detalhadas'))->keyBy('campo'))
            ->get('exige_atestado')->toMatchArray(['valor' => 'sim', 'pagina' => 2, 'fonte' => 'edital'])
            ->get('prazo_execucao')->toMatchArray(['valor' => null, 'detalhe' => '90 (noventa) dias corridos'])
            ->get('data_sessao')->toMatchArray(['detalhe' => '15/01/2027 as 09:00h', 'pagina' => 1])
            ->get('exige_prova_conceito')->toMatchArray(['valor' => 'nao_identificado', 'trecho' => null, 'fonte' => null]);
        $this->getJson('/api/v1/contratacoes?exige_atestado=sim')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/contratacoes?exige_atestado=nao_identificado')->assertJsonPath('meta.total', 0);
    });

    it('não baixa de novo o que já leu', function () {
        Http::fake(['*' => Http::response(file_get_contents(edital('edital.pdf')))]);
        ler($this->contratacao);
        ler($this->contratacao);

        Http::assertSentCount(1);
        expect(LeituraEdital::count())->toBe(1);
    });

    it('arquivo que não abre fica marcado e não impede a leitura', function (int $status, string $corpo, string $erro) {
        Http::fake(['*' => Http::response($corpo, $status)]);

        ler($this->contratacao);

        expect($this->arquivo->refresh())->leitura->toBe('falhou')->leitura_erro->toContain($erro)
            ->and(LeituraEdital::sole()->status)->toBe('sem_texto');
    })->with([[404, '{}', '404'], [302, '', '302'], [200, 'MZ', 'não suportado']]);

    it('pausa do PNCP não vira falha do arquivo', function () {
        Http::fake(['*' => Http::response('', 503)]);

        expect(fn () => ler($this->contratacao))->toThrow(PncpIndisponivel::class);
        expect($this->arquivo->refresh()->leitura)->toBeNull();
    });

    it('não busca endereço fora do PNCP', function (string $url) {
        $this->arquivo->update(['url' => $url]);

        ler($this->contratacao);

        Http::assertNothingSent();
        expect($this->arquivo->refresh()->leitura_erro)->toContain('fora do PNCP');
    })->with(['http://pncp.gov.br/x', 'https://169.254.169.254/x', 'https://pncp.gov.br.exemplo.test/x', 'file:///etc/passwd']);

    it('não insiste no arquivo que derrubou o leitor', function () {
        $this->arquivo->update(['leitura' => 'lendo']);

        ler($this->contratacao);

        Http::assertNothingSent();
        expect($this->arquivo->refresh()->leitura)->toBe('falhou');
    });

    it('arquivo substituído no PNCP volta para a fila de leitura', function () {
        $this->arquivo->update(['leitura' => 'lido']);
        Queue::fake([LerEdital::class]);
        Http::fake(['*/itens*' => Http::response([]), '*/arquivos' => Http::response([['sequencialDocumento' => 1, 'titulo' => 'Edital retificado', 'url' => 'https://pncp.gov.br/2']])]);

        app()->call([new EnriquecerContratacao($this->contratacao->id), 'handle']);

        expect($this->arquivo->refresh()->leitura)->toBeNull();
        Queue::assertPushed(LerEdital::class);
    });

    it('enfileira só abertas que faltam ler', function () {
        Queue::fake();
        $encerrada = Contratacao::factory()->create(['data_encerramento' => now()->subDay()]);
        Arquivo::create(['contratacao_id' => $encerrada->id] + $this->arquivo->only(['sequencial', 'titulo', 'url', 'raw']));

        $this->artisan('radar:ler-editais')->assertSuccessful();

        Queue::assertPushedTimes(LerEdital::class, 1);
    });

    it('reaplica as regras ao que já foi lido, só quando pedido', function () {
        Queue::fake();
        LeituraEdital::create(['contratacao_id' => $this->contratacao->id, 'status' => 'ok', 'achados' => [], 'documentos_exigidos' => []]);

        $this->artisan('radar:ler-editais');
        Queue::assertNothingPushed();
        $this->artisan('radar:ler-editais --refazer');
        Queue::assertPushedTimes(LerEdital::class, 1);
    });

    it('uma exigência lida no edital vale no filtro do perfil', function () {
        $this->perfil->update(['ocultar_atestado' => true]);
        Http::fake(['*' => Http::response(file_get_contents(edital('edital.pdf')))]);

        ler($this->contratacao);

        expect(Avaliacao::sole()->compativel)->toBeFalse();
    });
});

it('lê de novo a pedido e entrega a cópia só como anexo', function () {
    $this->actingAs($this->user);
    Queue::fake();
    $this->arquivo->update(['leitura' => 'falhou']);
    $this->postJson("/api/v1/contratacoes/{$this->contratacao->id}/ler-edital")->assertAccepted();
    Queue::assertPushed(LerEdital::class);
    expect($this->arquivo->refresh()->leitura)->toBeNull();

    $this->getJson("/api/v1/arquivos/{$this->arquivo->id}/copia")->assertNotFound();
    Storage::disk('local')->put('editais/1/1', '<script>');
    $this->arquivo->update(['caminho' => 'editais/1/1']);
    $r = $this->get("/api/v1/arquivos/{$this->arquivo->id}/copia")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($r->headers->get('Content-Disposition'))->toStartWith('attachment')->and($r->headers->get('Content-Type'))->toBe('application/octet-stream');
});

it('apaga cópias antigas, menos as de licitações em que a empresa participa', function () {
    $participa = Contratacao::factory()->create(['data_encerramento' => now()->subYear()]);
    Participacao::create(['empresa_id' => $this->user->empresa_id, 'contratacao_id' => $participa->id, 'etapa' => 'ganha']);
    $this->contratacao->update(['data_encerramento' => now()->subYear()]);
    $this->arquivo->update(['caminho' => 'editais/1/1']);
    $fica = Arquivo::create(['contratacao_id' => $participa->id, 'caminho' => 'editais/2/1'] + $this->arquivo->only(['sequencial', 'titulo', 'url', 'raw']));
    Storage::disk('local')->put('editais/1/1', 'a');
    Storage::disk('local')->put('editais/2/1', 'b');

    $this->artisan('radar:limpar-arquivos')->assertSuccessful();

    Storage::disk('local')->assertMissing('editais/1/1')->assertExists('editais/2/1');
    expect($this->arquivo->refresh()->caminho)->toBeNull()->and($fica->refresh()->caminho)->not->toBeNull();
});
