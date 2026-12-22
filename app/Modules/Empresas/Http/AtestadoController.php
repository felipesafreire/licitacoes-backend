<?php

namespace App\Modules\Empresas\Http;

use App\Modules\Classificacoes\Domain\Categoria;
use App\Modules\Empresas\Application\Anexos;
use App\Modules\Empresas\Models\Atestado;
use App\Modules\PerfisDeBusca\Application\RecalcularScores;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class AtestadoController
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => Atestado::where('empresa_id', $request->user()->empresa_id)->orderBy('id')->get()->map($this->formatar(...))]);
    }

    public function store(Request $request): JsonResponse
    {
        $atestado = (new Atestado($this->validar($request)))->forceFill(['empresa_id' => $request->user()->empresa_id]);
        $atestado->save();
        RecalcularScores::dispatch();

        return response()->json(['data' => $this->formatar($atestado->refresh())], 201);
    }

    public function update(Request $request, Atestado $atestado): JsonResponse
    {
        Gate::authorize('alterar', $atestado);
        $atestado->update($this->validar($request));
        RecalcularScores::dispatch();

        return response()->json(['data' => $this->formatar($atestado)]);
    }

    public function destroy(Atestado $atestado, Anexos $anexos): Response
    {
        Gate::authorize('alterar', $atestado);
        $anexos->remover($atestado);
        $atestado->delete();
        RecalcularScores::dispatch();

        return response()->noContent();
    }

    /** @return array{id: int, descricao: string, cliente: string, meses: int|null, categorias: list<string>, arquivo: string|null} */
    private function formatar(Atestado $a): array
    {
        return ['id' => $a->id, 'descricao' => $a->descricao, 'cliente' => $a->cliente, 'meses' => $a->meses, 'categorias' => $a->categorias, 'arquivo' => $a->arquivo_nome];
    }

    /** @return array<string, mixed> */
    private function validar(Request $request): array
    {
        return $request->validate([
            'descricao' => ['required', 'string', 'max:500'],
            'cliente' => ['required', 'string', 'max:255'],
            'meses' => ['nullable', 'integer', 'min:1', 'max:600'],
            'categorias' => ['required', 'array', 'min:1'],
            'categorias.*' => ['distinct', Rule::enum(Categoria::class)],
        ]);
    }
}
