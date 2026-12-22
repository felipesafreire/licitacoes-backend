<?php

namespace App\Modules\Monitoramento\Http;

use App\Modules\Monitoramento\Application\AgendarSincronizacao;
use App\Modules\Monitoramento\Domain\TipoSincronizacao;
use App\Modules\Monitoramento\Models\SyncLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SincronizacaoController
{
    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate(['status' => ['nullable', 'in:pendente,executando,concluido,falhou'], 'page' => ['integer', 'min:1']]);
        $pagina = SyncLog::when($filtros['status'] ?? null, fn ($q, $s) => $q->where('status', $s))->latest('updated_at')->latest('id')->paginate(25);

        return response()->json([
            'data' => $pagina->getCollection()->map(fn (SyncLog $l) => [
                ...$l->only(['id', 'tipo', 'modalidade_id', 'status', 'proxima_pagina', 'total_paginas', 'registros', 'novos', 'alterados', 'erro']),
                'data_ref' => $l->data_ref->toDateString(),
                'iniciado_em' => $l->iniciado_em?->toIso8601String(),
                'terminado_em' => $l->terminado_em?->toIso8601String(),
            ]),
            'meta' => ['current_page' => $pagina->currentPage(), 'last_page' => $pagina->lastPage(), 'per_page' => $pagina->perPage(), 'total' => $pagina->total()],
        ]);
    }

    public function store(AgendarSincronizacao $agendar): JsonResponse
    {
        $criadas = $agendar->executar(TipoSincronizacao::Publicacao, today());

        return response()->json(['message' => $criadas ? 'Sincronização iniciada.' : 'Já existe uma sincronização de hoje em andamento.', 'agendadas' => $criadas], 202);
    }
}
