<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** CSV que o Excel em português abre direto: ponto e vírgula, vírgula decimal e BOM. */
final class Csv
{
    public const int MAXIMO = 5000;

    /**
     * @param  list<string>  $cabecalho
     * @param  iterable<list<string|int|float|null>>  $linhas
     */
    public static function baixar(string $nome, array $cabecalho, iterable $linhas): StreamedResponse
    {
        return response()->streamDownload(function () use ($cabecalho, $linhas) {
            $saida = fopen('php://output', 'w');
            fwrite($saida, "\xEF\xBB\xBF");
            fputcsv($saida, $cabecalho, ';', escape: '');
            foreach ($linhas as $linha) {
                fputcsv($saida, array_map(self::celula(...), $linha), ';', escape: '');
            }
            fclose($saida);
        }, $nome, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private static function celula(string|int|float|null $v): string
    {
        return match (true) {
            is_float($v) => number_format($v, 2, ',', ''),
            // O texto vem de terceiros: sem o apóstrofo a planilha executaria "=..." como fórmula.
            is_string($v) && preg_match('/^\s*[=+\-@]/', $v) === 1 => "'{$v}",
            default => (string) $v,
        };
    }
}
