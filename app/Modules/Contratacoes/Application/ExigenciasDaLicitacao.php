<?php

namespace App\Modules\Contratacoes\Application;

use App\Modules\Classificacoes\Domain\Exigencia;
use App\Modules\Contratacoes\Models\Contratacao;

/** Une o que a IA e a leitura por regras encontraram, cada item com trecho, documento e página. */
final class ExigenciasDaLicitacao
{
    /** Aparecem mesmo sem resposta: a pessoa precisa saber que o radar não encontrou. */
    private const array SEMPRE = ['exige_atestado', 'exige_prova_conceito', 'exige_visita_tecnica', 'exige_presencial', 'exige_registro_especifico', 'exclusivo_me_epp', 'margem_preferencia'];

    private const array ORDEM = [
        'data_sessao', 'exige_atestado', 'tempo_experiencia', 'exige_prova_conceito', 'exige_visita_presencial', 'exige_visita_tecnica', 'exige_presencial',
        'exige_registro_especifico', 'prazo_execucao', 'exclusivo_me_epp', 'beneficio_me_epp_local', 'margem_preferencia', 'cabe_me',
    ];

    private const array DADOS = ['data_sessao', 'tempo_experiencia', 'prazo_execucao'];

    /** @return list<array{campo: string, valor: string|null, detalhe: string|null, trecho: string|null, documento: string|null, pagina: int|null, fonte: string|null}> */
    public function montar(Contratacao $c): array
    {
        $edital = collect($c->leitura->achados ?? [])->keyBy('campo');
        $saida = [];
        foreach (self::ORDEM as $campo) {
            $ia = $this->daIa($c, $campo);
            $lido = $edital->get($campo);
            // Pela IA, visita e atendimento presencial são uma pergunta só.
            if (in_array($campo, ['exige_visita_tecnica', 'exige_presencial'], true) && ! $lido && isset($saida['exige_visita_presencial'])) {
                continue;
            }
            $nada = in_array($campo, self::SEMPRE, true) ? ['valor' => Exigencia::NaoIdentificado->value, 'detalhe' => null, 'trecho' => null, 'documento' => null, 'pagina' => null, 'fonte' => null] : null;
            if ($achado = $ia ?? ($lido ? $lido + ['fonte' => 'edital'] : $nada)) {
                $saida[$campo] = ['campo' => $campo] + $achado;
            }
        }

        return array_values($saida);
    }

    /** @return array{valor: string|null, detalhe: string|null, trecho: string|null, documento: string|null, pagina: int|null, fonte: string}|null */
    private function daIa(Contratacao $c, string $campo): ?array
    {
        $ia = $c->classificacao;
        $trecho = $ia->evidencias[$campo] ?? null;
        if (! $ia || $trecho === null) {
            return null; // Sem trecho conferido, a IA não chegou a uma conclusão.
        }
        $dado = in_array($campo, self::DADOS, true);
        $valor = $ia->analise[$campo] ?? $ia->getAttributes()[$campo] ?? null;

        return [
            'valor' => $dado ? null : $valor,
            'detalhe' => $dado ? $valor : match ($campo) {
                'exige_atestado' => $ia->atestado_detalhe,
                'exige_registro_especifico' => $ia->registro_detalhe,
                default => null,
            },
            'trecho' => $trecho,
            'documento' => $ia->analise['origens'][$campo]['documento'] ?? null,
            'pagina' => $ia->analise['origens'][$campo]['pagina'] ?? null,
            'fonte' => 'ia',
        ];
    }
}
