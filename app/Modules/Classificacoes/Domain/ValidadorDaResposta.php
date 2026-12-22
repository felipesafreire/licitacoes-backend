<?php

namespace App\Modules\Classificacoes\Domain;

use App\Support\Texto;

/** Converte a resposta da IA em colunas e descarta afirmações sem trecho literal no texto analisado. */
final class ValidadorDaResposta
{
    public const array EXIGENCIAS = ['exige_atestado', 'exige_prova_conceito', 'exige_visita_presencial', 'exige_registro_especifico', 'beneficio_me_epp_local', 'cabe_me'];

    /** Só o edital responde; ficam em "analise", junto com DADOS e os requisitos eliminatórios. */
    public const array EXIGENCIAS_EDITAL = ['exclusivo_me_epp', 'margem_preferencia'];

    public const array DADOS = ['prazo_execucao', 'data_sessao', 'tempo_experiencia'];

    private const int MAX_REQUISITOS = 20;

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
            'analise' => ['resumo_edital' => $this->texto($dados, 'resumo_edital', 3000), 'requisitos_eliminatorios' => []],
        ];

        $normalizado = Texto::normalizar($texto);
        foreach ([...self::EXIGENCIAS, ...self::EXIGENCIAS_EDITAL] as $campo) {
            $valor = is_string($dados[$campo]['valor'] ?? null) ? Exigencia::tryFrom($dados[$campo]['valor']) : null;
            $evidencia = $dados[$campo]['evidencia'] ?? null;
            if (! $valor || ! is_string($evidencia)) {
                throw new RespostaInvalida("{$campo} inválido");
            }
            if ($valor !== Exigencia::NaoIdentificado && ! $this->literal($evidencia, $normalizado)) {
                $valor = Exigencia::NaoIdentificado;
            }
            if (in_array($campo, self::EXIGENCIAS_EDITAL, true)) {
                $saida['analise'][$campo] = $valor->value;
            } else {
                $saida[$campo] = $valor->value;
            }
            if ($valor !== Exigencia::NaoIdentificado) {
                $saida['evidencias'][$campo] = $evidencia;
            }
        }
        foreach (self::DADOS as $campo) {
            $dado = is_array($dados[$campo] ?? null) ? $dados[$campo] : [];
            $detalhe = $this->texto($dado, 'texto', campo: $campo);
            $evidencia = $this->texto($dado, 'evidencia', campo: $campo);
            if ($detalhe !== '' && $this->literal($evidencia, $normalizado)) {
                $saida['analise'][$campo] = $detalhe;
                $saida['evidencias'][$campo] = $evidencia;
            }
        }
        if (! is_array($dados['requisitos_eliminatorios'] ?? null)) {
            throw new RespostaInvalida('requisitos_eliminatorios ausente');
        }
        foreach (array_slice($dados['requisitos_eliminatorios'], 0, self::MAX_REQUISITOS) as $requisito) {
            $requisito = is_array($requisito) ? $requisito : [];
            $evidencia = $this->texto($requisito, 'evidencia', campo: 'requisitos_eliminatorios');
            if ($this->literal($evidencia, $normalizado)) {
                $saida['analise']['requisitos_eliminatorios'][] = ['requisito' => $this->texto($requisito, 'requisito', campo: 'requisitos_eliminatorios'), 'trecho' => $evidencia];
            }
        }
        $saida['atestado_detalhe'] = $saida['exige_atestado'] === Exigencia::Sim->value ? ($this->texto($dados, 'atestado_detalhe') ?: null) : null;
        $saida['registro_detalhe'] = $saida['exige_registro_especifico'] === Exigencia::Sim->value ? ($this->texto($dados, 'registro_detalhe') ?: null) : null;

        return $saida;
    }

    private function literal(string $evidencia, string $textoNormalizado): bool
    {
        $trecho = Texto::normalizar($evidencia);

        return $trecho !== '' && str_contains($textoNormalizado, $trecho);
    }

    /** @param array<mixed> $dados */
    private function texto(array $dados, string $chave, int $limite = 1000, ?string $campo = null): string
    {
        if (! is_string($dados[$chave] ?? null)) {
            throw new RespostaInvalida(($campo ?? $chave).' ausente');
        }

        return mb_substr(trim($dados[$chave]), 0, $limite);
    }
}
