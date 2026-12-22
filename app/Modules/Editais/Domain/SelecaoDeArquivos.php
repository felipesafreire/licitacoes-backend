<?php

namespace App\Modules\Editais\Domain;

use App\Support\Texto;

/** Escolhe os arquivos que mais trazem exigências. */
final class SelecaoDeArquivos
{
    private const int SEM_PISTA = 5;

    /**
     * @template T
     *
     * @param  iterable<T>  $arquivos
     * @param  callable(T): ?int  $prioridade
     * @return list<T>
     */
    public static function escolher(iterable $arquivos, callable $prioridade, int $limite): array
    {
        $grupos = [];
        foreach ($arquivos as $arquivo) {
            if (($p = $prioridade($arquivo)) !== null) {
                $grupos[$p][] = $arquivo;
            }
        }
        ksort($grupos);
        // Arquivo sem pista no nome só vale a leitura quando não há nada melhor.
        if (count($grupos) > 1) {
            unset($grupos[self::SEM_PISTA]);
        }

        return array_slice(array_merge(...array_values($grupos)), 0, $limite);
    }

    /** Menor número, maior prioridade; null fica de fora. */
    public static function prioridade(?string $tipo, string $nome): ?int
    {
        $texto = Texto::normalizar((string) preg_replace('/[_+.-]|%20/', ' ', "{$tipo} {$nome}"));

        return match (true) {
            (bool) preg_match('/homologac|adjudicac|resultado|extrato|mapa de risco|\bata\b|contrato assinado/', $texto) => null,
            (bool) preg_match('/\bedital|instrumento convocatorio/', $texto) => 1,
            (bool) preg_match('/termo\W{0,3}de\W{0,3}refer|projeto basico|\btr\b/', $texto) => 2,
            (bool) preg_match('/aviso/', $texto) => 3,
            (bool) preg_match('/anexo|habilitac|especificac/', $texto) => 4,
            (bool) preg_match('/outros documentos|\.?(pdf|docx?|odt|rtf)$/', $texto) => self::SEM_PISTA,
            default => null,
        };
    }
}
