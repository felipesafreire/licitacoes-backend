<?php

namespace App\Modules\Classificacoes\Http;

use App\Modules\Classificacoes\Application\Jobs\RefazerTriagem;
use App\Modules\Classificacoes\Domain\FiltroDeterministico;
use App\Modules\Classificacoes\Models\RegraClassificacao;
use App\Support\Texto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class RegraController
{
    private const array CAMPOS = ['id', 'grupo', 'termo', 'peso', 'ativo'];

    public function index(): JsonResponse
    {
        return response()->json(['data' => RegraClassificacao::orderBy('grupo')->orderBy('termo')->get(self::CAMPOS)]);
    }

    public function store(Request $request): JsonResponse
    {
        $regra = RegraClassificacao::create($this->validar($request) + ['ativo' => true]);
        RefazerTriagem::dispatch();

        return response()->json(['data' => $regra->only(self::CAMPOS)], 201);
    }

    public function update(Request $request, RegraClassificacao $regra): JsonResponse
    {
        $regra->update($this->validar($request, $regra));
        RefazerTriagem::dispatch();

        return response()->json(['data' => $regra->only(self::CAMPOS)]);
    }

    public function destroy(RegraClassificacao $regra): Response
    {
        $regra->delete();
        RefazerTriagem::dispatch();

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, ?RegraClassificacao $regra = null): array
    {
        $request->merge(['termo' => Texto::normalizar((string) $request->input('termo'))]);

        return $request->validate([
            'grupo' => ['required', Rule::in(FiltroDeterministico::GRUPOS)],
            'termo' => ['required', 'string', 'min:2', 'max:120', Rule::unique('regras_classificacao')->where('grupo', $request->input('grupo'))->ignore($regra)],
            'peso' => ['required', 'integer', 'between:0,50'],
            'ativo' => ['sometimes', 'boolean'],
        ]);
    }
}
