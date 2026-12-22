<?php

namespace App\Support;

final class Texto
{
    /** Minúsculas, sem acento e com espaços simples. */
    public static function normalizar(string $texto): string
    {
        $texto = strtr(mb_strtolower($texto), [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c',
        ]);

        return trim((string) preg_replace('/\s+/u', ' ', $texto));
    }

    /** Mesma transformação da coluna gerada contratacoes.busca. */
    public static function paraBusca(string $texto): string
    {
        return (string) preg_replace('/ais\b/u', 'al', self::normalizar($texto));
    }
}
