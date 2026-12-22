<?php

namespace App\Modules\Monitoramento\Http;

use App\Modules\Classificacoes\Application\ControleDeOrcamento;
use App\Modules\Contratacoes\Application\BuscarContratacoes;
use App\Modules\Contratacoes\Http\ContratacaoResource;
use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Monitoramento\Models\SyncLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

final class DashboardController
{
    public function __invoke(Request $request, BuscarContratacoes $buscar, ControleDeOrcamento $orcamento): JsonResponse
    {
        /** @var Builder<Contratacao> $base oportunidades compatíveis com o perfil e não descartadas */
        $base = $buscar->base($request->user()->empresa_id)
            ->where('contratacoes.candidata', true)->where('avaliacoes.compativel', true)
            ->where(fn ($q) => $q->whereNull('interesses.status')->orWhere('interesses.status', '!=', 'descartado'));
        $abertas = fn () => (clone $base)->abertas();
        $contar = fn (string $coluna, int $limite) => (clone $base)->toBase()
            ->selectRaw("{$coluna} as chave, count(*) as total")->groupByRaw($coluna)->orderByDesc('total')->limit($limite)->get();

        return response()->json(['data' => [
            'total' => (clone $base)->count(),
            'novas' => (clone $base)->where('contratacoes.data_publicacao', '>=', today()->subDay())->count(),
            'abertas' => $abertas()->count(),
            'encerrando' => $abertas()->where('contratacoes.data_encerramento', '<=', now()->addDays(7))->count(),
            'valor_abertas' => round((float) $abertas()->sum('contratacoes.valor_estimado'), 2),
            'por_categoria' => $contar('coalesce(classificacoes.categoria, contratacoes.triagem_categoria)', 5),
            'por_uf' => $contar('contratacoes.uf', 10),
            'evolucao' => (clone $base)->toBase()->where('contratacoes.data_publicacao', '>=', today()->subDays(29))
                ->selectRaw('contratacoes.data_publicacao::date as dia, count(*) as total')->groupBy('dia')->orderBy('dia')->get(),
            'melhores' => ContratacaoResource::collection($buscar->comResumo($abertas())->orderByDesc('avaliacoes.score')->orderBy('contratacoes.data_encerramento')->limit(5)->get()),
            'ultima_sincronizacao' => SyncLog::where('status', SyncLog::CONCLUIDO)->latest('terminado_em')->first()?->terminado_em?->toIso8601String(),
            'ia' => ['impedimento' => $orcamento->impedimento(), 'gasto_hoje_usd' => $request->user()->operador ? $orcamento->gastoHoje() : null, 'gasto_mes_usd' => $request->user()->operador ? $orcamento->gastoNoMes() : null],
            'servicos' => [
                'worker' => Cache::has('pulso:worker'),
                'leitor' => Cache::has('pulso:leitor'),
                'agendador' => Cache::has('pulso:agendador'),
                'filas' => array_sum(array_map(fn (string $f) => Queue::size($f), ['alertas', 'default', 'sync', 'carga', 'leitura'])),
                'sincronizacoes_com_falha' => SyncLog::where('status', SyncLog::FALHOU)->count(),
            ],
        ]]);
    }
}
