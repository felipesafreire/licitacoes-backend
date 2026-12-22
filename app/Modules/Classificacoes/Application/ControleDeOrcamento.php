<?php

namespace App\Modules\Classificacoes\Application;

use App\Modules\Classificacoes\Models\Classificacao;
use App\Modules\Classificacoes\Models\ConfiguracaoIa;

final class ControleDeOrcamento
{
    /** Motivo pelo qual a IA não pode ser usada agora, ou null se estiver liberada. */
    public function impedimento(): ?string
    {
        $config = ConfiguracaoIa::atual();

        return match (true) {
            blank(config('radar.ia.chave')) => 'sem_chave',
            ! $config->ativa => 'desativada',
            $this->gastoHoje() >= $config->limite_diario_usd => 'limite_diario',
            $this->gastoNoMes() >= $config->limite_mensal_usd => 'limite_mensal',
            default => null,
        };
    }

    public function gastoHoje(): float
    {
        return (float) Classificacao::where('created_at', '>=', today())->sum('custo_usd');
    }

    public function gastoNoMes(): float
    {
        return (float) Classificacao::where('created_at', '>=', today()->startOfMonth())->sum('custo_usd');
    }

    public function custo(string $modelo, int $entrada, int $saida): float
    {
        // Modelo fora da tabela usa o maior preço conhecido: o limite erra para menos gasto.
        /** @var array<string, array{float, float}> $precos */
        $precos = config('radar.ia.precos');
        [$porEntrada, $porSaida] = $precos[$modelo] ?? max($precos);

        return round(($entrada * $porEntrada + $saida * $porSaida) / 1_000_000, 6);
    }
}
