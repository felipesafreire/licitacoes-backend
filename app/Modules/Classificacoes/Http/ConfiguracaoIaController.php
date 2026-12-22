<?php

namespace App\Modules\Classificacoes\Http;

use App\Modules\Classificacoes\Application\ControleDeOrcamento;
use App\Modules\Classificacoes\Models\ConfiguracaoIa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ConfiguracaoIaController
{
    public function __construct(private readonly ControleDeOrcamento $orcamento) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => [
            ...ConfiguracaoIa::atual()->only(['ativa', 'modelo', 'limite_diario_usd', 'limite_mensal_usd']),
            'modelos' => array_keys(config('radar.ia.precos')),
            'chave_configurada' => filled(config('radar.ia.chave')),
            'impedimento' => $this->orcamento->impedimento(),
            'gasto_hoje_usd' => $this->orcamento->gastoHoje(),
            'gasto_mes_usd' => $this->orcamento->gastoNoMes(),
        ]]);
    }

    public function update(Request $request): JsonResponse
    {
        ConfiguracaoIa::atual()->update($request->validate([
            'ativa' => ['required', 'boolean'],
            'modelo' => ['required', Rule::in(array_keys(config('radar.ia.precos')))],
            'limite_diario_usd' => ['required', 'numeric', 'between:0,1000'],
            'limite_mensal_usd' => ['required', 'numeric', 'between:0,10000', 'gte:limite_diario_usd'],
        ]));

        return $this->show();
    }
}
