<?php

namespace App\Modules\PerfisDeBusca\Http;

use App\Modules\PerfisDeBusca\Application\RecalcularScores;
use App\Modules\PerfisDeBusca\Models\Municipio;
use App\Modules\PerfisDeBusca\Models\PerfilBusca;
use App\Support\Texto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PerfilController
{
    public function show(Request $request): JsonResponse
    {
        return $this->responder(PerfilBusca::daEmpresa($request->user()->empresa_id));
    }

    public function update(PerfilRequest $request): JsonResponse
    {
        $perfil = PerfilBusca::daEmpresa($request->user()->empresa_id);
        $perfil->update($request->validated());
        RecalcularScores::dispatch();

        return $this->responder($perfil);
    }

    public function municipios(Request $request): JsonResponse
    {
        $q = $request->validate(['q' => ['required', 'string', 'min:2', 'max:60']])['q'];
        $prefixo = addcslashes(Texto::normalizar($q), '%_\\').'%';

        return response()->json(['data' => Municipio::whereRaw("translate(lower(nome), 'áàâãäéèêëíìîïóòôõöúùûüç', 'aaaaaeeeeiiiiooooouuuuc') like ?", [$prefixo])
            ->orderBy('nome')->limit(20)->get(['codigo_ibge', 'nome', 'uf'])]);
    }

    private function responder(PerfilBusca $p): JsonResponse
    {
        return response()->json(['data' => [
            ...$p->only(['brasil_todo', 'raio_km', 'valor_min', 'valor_max', 'categorias', 'modalidades', 'somente_abertas', 'ocultar_atestado',
                'ocultar_prova_conceito', 'ocultar_presencial', 'score_minimo_alerta', 'pesos']),
            'municipios' => Municipio::whereIn('codigo_ibge', $p->municipios)->orderBy('nome')->get(['codigo_ibge', 'nome', 'uf']),
        ]]);
    }
}
