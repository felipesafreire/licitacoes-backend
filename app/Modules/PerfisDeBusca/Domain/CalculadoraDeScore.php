<?php

namespace App\Modules\PerfisDeBusca\Domain;

use App\Modules\Classificacoes\Domain\Categoria;
use App\Modules\Classificacoes\Domain\Exigencia;

/** Fórmula documentada em docs/architecture/score.md. */
final class CalculadoraDeScore
{
    public const array PESOS_PADRAO = [
        'software' => 35, 'regiao' => 15, 'valor' => 10, 'prazo' => 10,
        'complexidade' => 10, 'exigencias' => 10, 'presencial' => 5, 'atestados' => 5,
    ];

    /** @param array<string, int|float> $pesos */
    public function calcular(DadosDoScore $d, array $pesos): Score
    {
        $fracoes = [
            'software' => $this->software($d),
            'regiao' => $d->naRegiao ? 1 : ($d->aceitaBrasilTodo ? 0.6 : 0),
            'valor' => ! $d->valorConhecido ? 0.5 : (float) $d->valorNaFaixa,
            'prazo' => match (true) {
                $d->horasAteEncerrar === null => 0.5,
                $d->horasAteEncerrar <= 0 => 0,
                $d->horasAteEncerrar < 48 => 0.2,
                $d->horasAteEncerrar < 120 => 0.6,
                default => 1,
            },
            'complexidade' => match ($d->complexidade) {
                'baixa' => 1, 'media' => 0.7, 'alta' => 0.4, default => 0.5,
            },
            'exigencias' => ($this->livreDe($d->provaConceito) + $this->livreDe($d->registro)) / 2,
            'presencial' => $d->presencial === Exigencia::Sim ? (float) $d->naRegiao : $this->livreDe($d->presencial),
            'atestados' => $d->atestado === Exigencia::Sim ? (float) $d->temAtestadoCompativel : $this->livreDe($d->atestado),
        ];

        $soma = array_sum(array_intersect_key($pesos, $fracoes)) ?: 1;
        $exatas = [];
        foreach ($fracoes as $nome => $fracao) {
            $exatas[$nome] = $fracao * ($pesos[$nome] ?? 0) * 100 / $soma;
        }

        return new Score((int) round(array_sum($exatas)), array_map(fn (float $v) => round($v, 1), $exatas));
    }

    private function software(DadosDoScore $d): float
    {
        $categoria = match ($d->categoria) {
            Categoria::SobMedida, Categoria::Site => 1.0,
            Categoria::Saas => 0.3,
            Categoria::Revenda => 0.1,
            Categoria::Outros => 0.0,
        };

        return $d->scoreIa === null ? $categoria : 0.6 * $categoria + 0.4 * $d->scoreIa / 100;
    }

    private function livreDe(Exigencia $e): float
    {
        return match ($e) {
            Exigencia::Nao => 1.0, Exigencia::NaoIdentificado => 0.5, Exigencia::Sim => 0.0,
        };
    }
}
