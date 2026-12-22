<?php

use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Contratacoes\Models\Item;
use App\Modules\Empresas\Models\User;
use App\Modules\Participacoes\Application\PacoteDaProposta;
use App\Modules\Participacoes\Models\DocumentoEmpresa;
use App\Support\CpfCnpj;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

const DADOS_EMPRESA = [
    'razao_social' => 'Ação & Código Ltda <b>', 'cnpj' => '11.222.333/0001-81', 'porte' => 'me', 'endereco' => 'Rua Um, 10', 'cidade' => 'Assis', 'uf' => 'SP', 'cep' => '19800-000',
    'telefone' => '(18) 3322-0000', 'email' => 'contato@radar.example', 'representante_nome' => 'Pessoa Teste', 'representante_cpf' => '529.982.247-25', 'representante_cargo' => 'Sócio administrador', 'banco' => null, 'agencia' => null, 'conta' => null,
];

beforeEach(function () {
    Storage::fake('local');
    $this->user = User::factory()->admin()->create()->fresh();
    $this->actingAs($this->user);
    $this->contratacao = Contratacao::factory()->create();
    foreach ([[1, '3.0000', '100.0000'], [2, null, null]] as [$numero, $quantidade, $valor]) {
        Item::create(['contratacao_id' => $this->contratacao->id, 'numero' => $numero, 'descricao' => "Serviço {$numero}", 'quantidade' => $quantidade, 'unidade_medida' => 'mês', 'valor_unitario_estimado' => $valor, 'raw' => []]);
    }
    $this->rota = "/api/v1/contratacoes/{$this->contratacao->id}/participacao";
    $this->corpo = ['precos' => [['numero' => 1, 'preco' => 33.3333], ['numero' => 2, 'preco' => 1000.1]], 'validade_dias' => 90, 'prazo_execucao' => '12 meses', 'observacao' => null, 'declaracoes' => ['menor']];
});

function textoDoPdf(string $pdf): string
{
    return (string) preg_replace('/\s+/u', ' ', Process::input($pdf)->run(['pdftotext', '-layout', '-', '-'])->throw()->output());
}

it('guarda preços, soma e leva o total para o acompanhamento', function () {
    $this->getJson("{$this->rota}/proposta")->assertNotFound();
    $this->putJson($this->rota, ['etapa' => 'preparando'])->assertOk();
    $this->getJson("{$this->rota}/proposta")->assertOk()->assertJsonPath('data.validade_dias', 60)->assertJsonPath('data.total', '0.00')->assertJsonPath('data.empresa_preenchida', false);

    $this->putJson("{$this->rota}/proposta", $this->corpo)->assertOk()
        ->assertJsonPath('data.itens.0.total', '100.00')->assertJsonPath('data.itens.1.total', '1000.10')->assertJsonPath('data.total', '1100.10');
    $this->getJson($this->rota)->assertJsonPath('data.valor_proposta', 1100.1);

    // Desistir de um item o tira da proposta.
    $this->putJson("{$this->rota}/proposta", ['precos' => [['numero' => 2, 'preco' => 5]]] + $this->corpo)->assertOk()->assertJsonPath('data.itens.0.preco', null)->assertJsonPath('data.total', '5.00');
});

it('recusa preço, item e declaração inválidos', function (array $troca, string $campo) {
    $this->putJson($this->rota, ['etapa' => 'preparando']);
    $this->putJson("{$this->rota}/proposta", $troca + $this->corpo)->assertUnprocessable()->assertJsonValidationErrors($campo);
})->with([
    [['precos' => [['numero' => 1, 'preco' => 0]]], 'precos.0.preco'],
    [['precos' => [['numero' => 1, 'preco' => 1.23456]]], 'precos.0.preco'],
    [['precos' => [['numero' => 99, 'preco' => 1]]], 'precos.0.numero'],
    [['precos' => [['numero' => 2, 'preco' => 1], ['numero' => 2, 'preco' => 2]]], 'precos.1.numero'],
    [['declaracoes' => ['inventada']], 'declaracoes.0'],
]);

it('gera o PDF e o pacote com os documentos em dia', function () {
    $this->putJson($this->rota, ['etapa' => 'preparando']);
    $this->putJson("{$this->rota}/proposta", $this->corpo);
    $this->getJson("{$this->rota}/proposta/pdf")->assertConflict();
    $this->putJson('/api/v1/empresa/dados', DADOS_EMPRESA)->assertOk();
    foreach (['fgts' => 30, 'cndt' => -1] as $tipo => $dias) {
        Storage::disk('local')->put("empresas/{$tipo}.pdf", $tipo);
        DocumentoEmpresa::create(['empresa_id' => $this->user->empresa_id, 'tipo' => $tipo, 'validade' => today()->addDays($dias), 'arquivo_caminho' => "empresas/{$tipo}.pdf", 'arquivo_nome' => 'x.pdf']);
    }

    $texto = textoDoPdf($this->get("{$this->rota}/proposta/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent());
    expect($texto)->toContain('Ação & Código Ltda <b>', '11.222.333/0001-81', '529.982.247-25', 'R$ 33,3333', 'R$ 1.100,10', 'mil e cem reais e dez centavos', '90 dias', '12 meses')
        ->not->toContain('Dados bancários');

    $arquivo = $this->get("{$this->rota}/proposta/pacote")->assertOk()->assertDownload("proposta-{$this->contratacao->id}.zip")->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive;
    $zip->open($arquivo);
    $nomes = array_map(fn (int $i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
    $leiaMe = $zip->getFromName('LEIA-ME.txt');
    expect($nomes)->toBe(['1-proposta.pdf', '2-declaracoes.pdf', 'documentos/01-certificado-de-regularidade-do-fgts-crf.pdf', 'LEIA-ME.txt'])
        ->and(textoDoPdf($zip->getFromName('2-declaracoes.pdf')))->toContain('Não emprega menor de dezoito anos')->not->toContain('microempresa')
        // Documento vencido não entra: aparece como pendente.
        ->and(explode('AINDA FALTAM', $leiaMe)[1])->toContain('CNDT')->not->toContain('menores');
    unlink($arquivo);
});

it('empresa de outro porte não declara ser ME ou EPP, mesmo que já tenha marcado', function () {
    $this->putJson($this->rota, ['etapa' => 'preparando']);
    $this->putJson("{$this->rota}/proposta", ['declaracoes' => ['me_epp', 'menor']] + $this->corpo)->assertJsonPath('data.declaracoes', ['menor', 'me_epp']);
    $this->putJson('/api/v1/empresa/dados', ['porte' => 'demais'] + DADOS_EMPRESA)->assertOk();

    $resposta = $this->getJson("{$this->rota}/proposta")->assertJsonPath('data.declaracoes', ['menor']);
    expect(array_column($resposta->json('data.opcoes'), 'valor'))->not->toContain('me_epp');
});

it('os dados da empresa ficam cifrados, só o administrador muda e outra empresa não vê', function () {
    $this->putJson('/api/v1/empresa/dados', ['cnpj' => '11.222.333/0001-80', 'representante_cpf' => '111.111.111-11'] + DADOS_EMPRESA)->assertJsonValidationErrors(['cnpj', 'representante_cpf']);
    $this->putJson('/api/v1/empresa/dados', DADOS_EMPRESA)->assertOk()->assertJsonPath('data.dados.cnpj', '11222333000181');
    expect(DB::table('empresas')->where('id', $this->user->empresa_id)->value('dados_proposta'))->not->toContain('52998224725');
    $this->putJson($this->rota, ['etapa' => 'preparando']);

    $this->actingAs(User::factory()->for($this->user->empresa)->create()->fresh());
    $this->getJson('/api/v1/empresa/dados')->assertOk()->assertJsonPath('data.preenchido', true);
    $this->putJson('/api/v1/empresa/dados', DADOS_EMPRESA)->assertForbidden();

    $this->actingAs(User::factory()->admin()->create()->fresh());
    $this->getJson('/api/v1/empresa/dados')->assertJsonPath('data.dados', null);
    foreach (['', '/pdf', '/pacote'] as $fim) {
        $this->getJson("{$this->rota}/proposta{$fim}")->assertNotFound();
    }
});

it('escreve valores por extenso', function (string $valor, string $texto) {
    expect(app(PacoteDaProposta::class)->porExtenso($valor))->toBe($texto);
})->with([['1.00', 'um real'], ['0.01', 'um centavo'], ['2000000.00', 'dois milhões de reais'], ['1234.56', 'mil duzentos e trinta e quatro reais e cinquenta e seis centavos']]);

it('confere CNPJ com letras', function () {
    expect(CpfCnpj::cnpjValido('12ABC34501DE35'))->toBeTrue()->and(CpfCnpj::cnpjValido('12ABC34501DE36'))->toBeFalse();
});
