<?php

use App\Modules\Empresas\Models\Atestado;
use App\Modules\Empresas\Models\User;
use App\Modules\Participacoes\Models\DocumentoEmpresa;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Queue::fake();
    Storage::fake('local');
    $this->admin = User::factory()->admin()->create()->fresh();
    $this->documento = DocumentoEmpresa::create(['empresa_id' => $this->admin->empresa_id, 'tipo' => 'fgts']);
    $this->url = "/api/v1/documentos/{$this->documento->id}/arquivo";
});

function pdf(string $nome = 'certidão.pdf'): UploadedFile
{
    return new UploadedFile(base_path('tests/Fixtures/editais/edital.pdf'), $nome, test: true);
}

it('guarda, baixa, troca e apaga o arquivo do documento', function () {
    $this->actingAs($this->admin)->post($this->url, ['arquivo' => pdf()])->assertOk()->assertJsonPath('data.arquivo', 'certidão.pdf');
    $primeiro = $this->documento->fresh()->arquivo_caminho;
    $baixado = $this->get($this->url)->assertOk()->assertDownload();
    expect($baixado->streamedContent())->toBe(file_get_contents(base_path('tests/Fixtures/editais/edital.pdf')))
        ->and($baixado->headers->get('Content-Type'))->toBe('application/octet-stream');

    $this->post($this->url, ['arquivo' => pdf('nova.pdf')])->assertOk();
    Storage::disk('local')->assertMissing($primeiro);
    $segundo = $this->documento->fresh()->arquivo_caminho;
    $this->deleteJson($this->url)->assertNoContent();
    Storage::disk('local')->assertMissing($segundo);
    $this->getJson($this->url)->assertNotFound();
});

it('apagar o registro apaga o arquivo', function () {
    $atestado = (new Atestado(['descricao' => 'a', 'cliente' => 'b', 'categorias' => ['outros']]))->forceFill(['empresa_id' => $this->admin->empresa_id]);
    $atestado->save();
    $this->actingAs($this->admin);
    $this->post("/api/v1/atestados/{$atestado->id}/arquivo", ['arquivo' => pdf()])->assertOk();
    $this->post($this->url, ['arquivo' => pdf()])->assertOk();
    expect(Storage::disk('local')->allFiles())->toHaveCount(2);

    $this->deleteJson("/api/v1/atestados/{$atestado->id}")->assertNoContent();
    $this->deleteJson("/api/v1/documentos/{$this->documento->id}")->assertNoContent();
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('outra empresa não vê nem troca, e usuário comum só baixa', function () {
    $this->actingAs($this->admin)->post($this->url, ['arquivo' => pdf()])->assertOk();
    $this->actingAs(User::factory()->for($this->admin->empresa)->create()->fresh());
    $this->get($this->url)->assertOk();
    $this->post($this->url, ['arquivo' => pdf()], ['Accept' => 'application/json'])->assertForbidden();

    $this->actingAs(User::factory()->admin()->create()->fresh());
    $this->getJson($this->url)->assertNotFound();
    $this->post($this->url, ['arquivo' => pdf()], ['Accept' => 'application/json'])->assertNotFound();
    $this->deleteJson($this->url)->assertNotFound();
});

it('recusa tipo perigoso, mesmo com extensão trocada, e arquivo grande', function () {
    $this->actingAs($this->admin);
    // Arquivo de verdade: o dublê do Laravel deduz o tipo pela extensão.
    file_put_contents($html = tempnam(sys_get_temp_dir(), 'anexo'), '<html><script>1</script></html>');
    foreach ([new UploadedFile($html, 'pagina.pdf', 'application/pdf', test: true), UploadedFile::fake()->create('grande.pdf', 10241, 'application/pdf')] as $arquivo) {
        $this->post($this->url, ['arquivo' => $arquivo], ['Accept' => 'application/json'])->assertJsonValidationErrorFor('arquivo');
    }
});

it('limita os arquivos por empresa', function () {
    DocumentoEmpresa::insert(array_map(fn (int $i) => ['empresa_id' => $this->admin->empresa_id, 'tipo' => 'outro', 'arquivo_caminho' => "x{$i}", 'arquivo_nome' => 'x'], range(1, 100)));
    $this->actingAs($this->admin)->post($this->url, ['arquivo' => pdf()], ['Accept' => 'application/json'])->assertJsonValidationErrorFor('arquivo');
});
