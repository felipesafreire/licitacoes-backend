<?php

namespace App\Modules\Classificacoes\Domain;

use App\Support\Texto;

/**
 * Triagem barata por palavras-chave. Grupos de regra:
 * ruido (frase removida antes da análise), software (indica software, sem dizer a categoria),
 * desenvolvimento, site, revenda, exclusao, e dois que só contam se houver sinal de software: saas
 * ("cessão de uso" também vale para imóvel) e contexto (termo amplo).
 */
final class FiltroDeterministico
{
    public const array GRUPOS = ['ruido', 'software', 'desenvolvimento', 'site', 'saas', 'revenda', 'exclusao', 'contexto'];

    private const int CORTE = 10;

    /** @var array<string, list<array{termo: string, peso: int, regex: string}>> */
    private array $regras = [];

    /** @param iterable<array{grupo: string, termo: string, peso: int}> $regras */
    public function __construct(iterable $regras)
    {
        foreach ($regras as $r) {
            // "*" no fim aceita qualquer terminação; sem ele, só o plural simples.
            $termo = Texto::normalizar($r['termo']);
            $base = preg_quote(rtrim($termo, '*'), '/');
            $regex = '/\b'.$base.(str_ends_with($termo, '*') ? '\w*' : 's?').'\b/';
            $this->regras[$r['grupo']][] = ['termo' => $r['termo'], 'peso' => $r['peso'], 'regex' => $regex];
        }
    }

    public function avaliar(string $texto): ResultadoTriagem
    {
        $texto = Texto::normalizar($texto);
        foreach ($this->regras['ruido'] ?? [] as $r) {
            $texto = (string) preg_replace($r['regex'], ' ', $texto);
        }

        $pontos = array_fill_keys(self::GRUPOS, 0);
        $termos = [];
        foreach ($this->regras as $grupo => $regras) {
            foreach ($grupo === 'ruido' ? [] : $regras as $r) {
                if (preg_match($r['regex'], $texto)) {
                    $pontos[$grupo] += $r['peso'];
                    $termos[$grupo][] = $r['termo'];
                }
            }
        }

        $software = $pontos['software'] + $pontos['desenvolvimento'] + $pontos['site'];
        if ($software > 0) {
            $software += $pontos['saas'] + $pontos['contexto'];
        } else {
            unset($termos['saas'], $termos['contexto']);
        }

        $producao = max($pontos['desenvolvimento'], $pontos['site']);
        $categoria = match (true) {
            $pontos['revenda'] >= self::CORTE && $pontos['revenda'] > $producao => Categoria::Revenda,
            $software < self::CORTE || $pontos['exclusao'] >= $software => Categoria::Outros,
            $pontos['saas'] > $producao => Categoria::Saas,
            $pontos['desenvolvimento'] >= $pontos['site'] && $pontos['desenvolvimento'] > 0 => Categoria::SobMedida,
            $pontos['site'] > 0 => Categoria::Site,
            default => Categoria::Saas,
        };

        return new ResultadoTriagem(
            ! in_array($categoria, [Categoria::Revenda, Categoria::Outros], true),
            $categoria,
            array_merge(...array_values($termos)),
        );
    }
}
