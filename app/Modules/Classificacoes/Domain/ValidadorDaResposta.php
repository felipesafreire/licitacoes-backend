<?php

namespace App\Modules\Classificacoes\Domain;

use App\Support\Texto;

/** Converte a resposta da IA em colunas e descarta afirmações sem trecho literal no texto analisado. */
final class ValidadorDaResposta
{
    public const array EXIGENCIAS = ['exige_atestado', 'exige_prova_conceito', 'exige_visita_presencial', 'exige_registro_especifico', 'beneficio_me_epp_local', 'cabe_me'];

    public const array COMPLEXIDADES = ['baixa', 'media', 'alta', 'nao_identificada'];

    /**
     * @param  array<mixed>  $dados
     * @return array<string, mixed>
     */
    public function validar(array $dados, string $texto): array
    {
        $score = $dados['score_aderencia'] ?? null;
        if (! is_int($score) || $score < 0 || $score > 100) {
            throw new RespostaInvalida('score_aderencia fora de 0 a 100');
        }
        $complexidade = $dados['complexidade_estimada'] ?? null;
        if (! in_array($complexidade, self::COMPLEXIDADES, true)) {
            throw new RespostaInvalida('complexidade_estimada inválida');
        }
        $categoria = is_string($dados['categoria'] ?? null) ? Categoria::tryFrom($dados['categoria']) : null;
        if (! $categoria) {
            throw new RespostaInvalida('categoria inválida');
        }

        $saida = [
            'categoria' => $categoria->value,
            'resumo' => $this->texto($dados, 'resumo'),
            'complexidade_estimada' => $complexidade,
            'score_aderencia' => $score,
            'motivo_score' => $this->texto($dados, 'motivo_score'),
            'evidencias' => [],
        ];

        $normalizado = Texto::normalizar($texto);
        foreach (self::EXIGENCIAS as $campo) {
            $valor = is_string($dados[$campo]['valor'] ?? null) ? Exigencia::tryFrom($dados[$campo]['valor']) : null;
            $evidencia = $dados[$campo]['evidencia'] ?? null;
            if (! $valor || ! is_string($evidencia)) {
                throw new RespostaInvalida("{$campo} inválido");
            }
            $trecho = Texto::normalizar($evidencia);
            if ($valor !== Exigencia::NaoIdentificado && ($trecho === '' || ! str_contains($normalizado, $trecho))) {
                $valor = Exigencia::NaoIdentificado;
            }
            $saida[$campo] = $valor->value;
            if ($valor !== Exigencia::NaoIdentificado) {
                $saida['evidencias'][$campo] = $evidencia;
            }
        }
        $saida['atestado_detalhe'] = $saida['exige_atestado'] === Exigencia::Sim->value ? ($this->texto($dados, 'atestado_detalhe') ?: null) : null;
        $saida['registro_detalhe'] = $saida['exige_registro_especifico'] === Exigencia::Sim->value ? ($this->texto($dados, 'registro_detalhe') ?: null) : null;

        return $saida;
    }

    /** @param array<mixed> $dados */
    private function texto(array $dados, string $campo): string
    {
        if (! is_string($dados[$campo] ?? null)) {
            throw new RespostaInvalida("{$campo} ausente");
        }

        return mb_substr(trim($dados[$campo]), 0, 1000);
    }
}
