<?php

namespace App\Modules\Empresas\Http;

use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Empresas\Models\Anotacao;
use App\Modules\Empresas\Models\Favorito;
use App\Modules\Empresas\Models\Interesse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class AcompanhamentoController
{
    public function interesse(Request $request, Contratacao $contratacao): JsonResponse
    {
        $dados = $request->validate(['status' => ['present', 'nullable', 'in:interessado,descartado']]);
        $chave = ['empresa_id' => $request->user()->empresa_id, 'contratacao_id' => $contratacao->id];
        if ($dados['status'] === null) {
            Interesse::where($chave)->delete();
        } else {
            Interesse::updateOrCreate($chave, ['status' => $dados['status'], 'user_id' => $request->user()->id]);
        }

        return response()->json(['data' => ['interesse' => $dados['status']]]);
    }

    public function favorito(Request $request, Contratacao $contratacao): JsonResponse
    {
        $favorito = $request->validate(['favorito' => ['required', 'boolean']])['favorito'];
        $chave = ['empresa_id' => $request->user()->empresa_id, 'contratacao_id' => $contratacao->id];
        $favorito ? Favorito::firstOrCreate($chave, ['user_id' => $request->user()->id]) : Favorito::where($chave)->delete();

        return response()->json(['data' => ['favorito' => (bool) $favorito]]);
    }

    public function anotacoes(Request $request, Contratacao $contratacao): JsonResponse
    {
        $notas = Anotacao::with('autor')->where('empresa_id', $request->user()->empresa_id)
            ->where('contratacao_id', $contratacao->id)->latest('id')->get();

        return response()->json(['data' => $notas->map($this->formatar(...))]);
    }

    public function anotar(Request $request, Contratacao $contratacao): JsonResponse
    {
        $dados = $request->validate(['texto' => ['required', 'string', 'max:5000']]);
        $nota = Anotacao::create($dados + [
            'empresa_id' => $request->user()->empresa_id, 'contratacao_id' => $contratacao->id, 'user_id' => $request->user()->id,
        ]);

        return response()->json(['data' => $this->formatar($nota)], 201);
    }

    public function apagarAnotacao(Anotacao $anotacao): Response
    {
        Gate::authorize('delete', $anotacao);
        $anotacao->delete();

        return response()->noContent();
    }

    /** @return array{id: int, texto: string, autor: string, autor_id: int, criada_em: string|null} */
    private function formatar(Anotacao $a): array
    {
        return ['id' => $a->id, 'texto' => $a->texto, 'autor' => $a->autor->name, 'autor_id' => $a->user_id, 'criada_em' => $a->created_at?->toIso8601String()];
    }
}
