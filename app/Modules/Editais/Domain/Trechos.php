<?php

namespace App\Modules\Editais\Domain;

use App\Support\Texto;

/** Procura no texto normalizado e devolve o trecho original, com documento e página. */
final class Trechos
{
    private const int ANTES = 160;

    private const int DEPOIS = 260;

    /** @var list<array{documento: string, pagina: int|null, original: string, normalizado: string}> */
    private array $paginas = [];

    /** @param list<Documento> $documentos */
    public function __construct(array $documentos)
    {
        foreach ($documentos as $d) {
            foreach ($d->paginas as $i => $texto) {
                $original = trim((string) preg_replace('/\s+/u', ' ', $texto));
                $this->paginas[] = ['documento' => $d->nome, 'pagina' => $d->paginado ? $i + 1 : null, 'original' => $original, 'normalizado' => Texto::normalizar($original)];
            }
        }
    }

    /**
     * @return iterable<array{frase: string, casamento: array<int|string, string>, trecho: string, documento: string, pagina: int|null}>
     */
    public function procurar(string $padrao): iterable
    {
        foreach ($this->paginas as $p) {
            preg_match_all($padrao, $p['normalizado'], $casos, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($casos as $caso) {
                [$inicio, $fim] = $this->limites($p['normalizado'], $caso[0][1], strlen($caso[0][0]));
                yield [
                    // Alguns PDFs separam a letra acentuada: "nã o será".
                    'frase' => (string) preg_replace('/\bna o\b/', 'nao', substr($p['normalizado'], $inicio, $fim - $inicio)),
                    'casamento' => array_map(fn (array $g) => $g[0], $caso),
                    'trecho' => trim(mb_substr($p['original'], mb_strlen(substr($p['normalizado'], 0, $inicio)), mb_strlen(substr($p['normalizado'], $inicio, $fim - $inicio)))),
                    'documento' => $p['documento'],
                    'pagina' => $p['pagina'],
                ];
            }
        }
    }

    /**
     * Onde está um trecho literal, inclusive quando ele atravessa a quebra de página.
     *
     * @return array{documento: string, pagina: int|null}|null
     */
    public function localizar(string $trecho): ?array
    {
        $alvo = Texto::normalizar($trecho);
        foreach ($alvo === '' ? [] : $this->paginas as $i => $p) {
            $seguinte = $this->paginas[$i + 1] ?? null;
            $emenda = $seguinte && $seguinte['documento'] === $p['documento'] ? ' '.$seguinte['normalizado'] : '';
            $posicao = strpos($p['normalizado'].$emenda, $alvo);
            if ($posicao !== false && $posicao < strlen($p['normalizado'])) {
                return ['documento' => $p['documento'], 'pagina' => $p['pagina']];
            }
        }

        return null;
    }

    /**
     * A frase em volta do termo, sem cortar palavras. Os limites caem sempre em espaço, então nunca no meio de um caractere.
     *
     * @return array{int, int}
     */
    private function limites(string $texto, int $posicao, int $tamanho): array
    {
        $antes = substr($texto, max(0, $posicao - self::ANTES), min($posicao, self::ANTES));
        $inicio = $posicao;
        if (preg_match('/^.*(?:[.;:]\s)(?=\D)/s', $antes, $m)) {
            $inicio = $posicao - strlen($antes) + strlen($m[0]);
        } elseif ($posicao <= self::ANTES) {
            $inicio = 0;
        } elseif (($espaco = strpos($antes, ' ')) !== false) {
            $inicio = $posicao - strlen($antes) + $espaco + 1;
        }

        $fimTermo = $posicao + $tamanho;
        $depois = substr($texto, $fimTermo, self::DEPOIS);
        $fim = $fimTermo;
        if (preg_match('/[.;](?=\s|$)/', $depois, $m, PREG_OFFSET_CAPTURE)) {
            $fim = $fimTermo + $m[0][1] + 1;
        } elseif (strlen($depois) < self::DEPOIS) {
            $fim = strlen($texto);
        } elseif (($espaco = strrpos($depois, ' ')) !== false) {
            $fim = $fimTermo + $espaco;
        }

        return [$inicio, $fim];
    }
}
