<?php

namespace App\Modules\Participacoes\Http;

use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Participacoes\Application\PacoteDaProposta;
use App\Modules\Participacoes\Domain\Declaracao;
use App\Modules\Participacoes\Models\Participacao;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Preços, declarações e arquivos da proposta. O envio é feito por uma pessoa, no portal da licitação. */
final class PropostaController
{
    public function __construct(private readonly PacoteDaProposta $pacote) {}

    public function show(Request $request, Contratacao $contratacao): JsonResponse
    {
        return $this->responder($this->participacao($request, $contratacao));
    }

    public function update(Request $request, Contratacao $contratacao): JsonResponse
    {
        $participacao = $this->participacao($request, $contratacao);
        $dados = $request->validate([
            'precos' => ['present', 'array', 'max:5000'],
            'precos.*.numero' => ['required', 'integer', 'distinct', Rule::exists('itens', 'numero')->where('contratacao_id', $contratacao->id)],
            'precos.*.preco' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999999999'],
            'validade_dias' => ['required', 'integer', 'between:1,365'],
            'prazo_execucao' => ['nullable', 'string', 'max:255'],
            'observacao' => ['nullable', 'string', 'max:2000'],
            'declaracoes' => ['present', 'array'],
            'declaracoes.*' => ['distinct', Rule::enum(Declaracao::class)],
        ]);
        // Texto, para o preço não passar por ponto flutuante.
        $dados['precos'] = (object) array_map(fn ($v) => bcadd((string) $v, '0', 4), array_column($dados['precos'], 'preco', 'numero'));
        $participacao->proposta = json_decode((string) json_encode($dados), true);
        $total = $this->pacote->total($this->pacote->itens($participacao));
        if (bccomp($total, '9999999999999', 2) > 0) {
            throw ValidationException::withMessages(['precos' => 'O total passou do limite aceito. Confira os preços.']);
        }
        $participacao->valor_proposta = (float) $total ?: null;
        $participacao->save();

        return $this->responder($participacao);
    }

    public function pdf(Request $request, Contratacao $contratacao): Response
    {
        return response($this->pacote->pdf($this->pronta($request, $contratacao)), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"proposta-{$contratacao->id}.pdf\"", 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function baixar(Request $request, Contratacao $contratacao): BinaryFileResponse
    {
        return response()->download($this->pacote->zip($this->pronta($request, $contratacao)), "proposta-{$contratacao->id}.zip", ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    private function participacao(Request $request, Contratacao $contratacao): Participacao
    {
        return Participacao::with(['contratacao.itens', 'contratacao.orgao', 'itens', 'empresa'])
            ->where('empresa_id', $request->user()->empresa_id)->where('contratacao_id', $contratacao->id)->firstOrFail();
    }

    private function pronta(Request $request, Contratacao $contratacao): Participacao
    {
        $p = $this->participacao($request, $contratacao);
        abort_if($p->empresa->dados_proposta === null, 409, 'Preencha os dados da empresa em Ajustes antes de gerar a proposta.');
        abort_if(! collect($this->pacote->itens($p))->contains(fn (array $i) => $i['preco'] !== null), 409, 'Informe o preço de pelo menos um item.');

        return $p;
    }

    private function responder(Participacao $p): JsonResponse
    {
        $itens = $this->pacote->itens($p);
        $documentos = $this->pacote->documentos($p);

        return response()->json(['data' => [
            'itens' => $itens,
            'total' => $this->pacote->total($itens),
            'validade_dias' => $p->proposta['validade_dias'] ?? 60,
            'prazo_execucao' => $p->proposta['prazo_execucao'] ?? null,
            'observacao' => $p->proposta['observacao'] ?? null,
            'declaracoes' => array_column($this->pacote->declaracoes($p), 'value'),
            'opcoes' => array_map(fn (Declaracao $d) => ['valor' => $d->value, 'titulo' => $d->titulo(), 'texto' => $d->texto()], $this->pacote->opcoes($p)),
            'empresa_preenchida' => $p->empresa->dados_proposta !== null,
            'documentos' => array_column($documentos['incluidos'], 'nome'),
            'documentos_faltam' => $documentos['faltam'],
        ]]);
    }
}
