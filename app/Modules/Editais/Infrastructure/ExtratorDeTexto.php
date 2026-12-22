<?php

namespace App\Modules\Editais\Infrastructure;

use App\Modules\Editais\Domain\ArquivoIlegivel;
use App\Modules\Editais\Domain\Documento;
use App\Modules\Editais\Domain\SelecaoDeArquivos;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use ZipArchive;

/** Tira texto de arquivos publicados por terceiros: o conteúdo decide o formato, e tudo tem limite de tempo e tamanho. */
final class ExtratorDeTexto
{
    /** Página com menos que isso é tratada como imagem digitalizada. */
    private const int MINIMO_POR_PAGINA = 40;

    private const int MAX_ENTRADAS_ZIP = 200;

    private const int MAX_DOCUMENTOS_ZIP = 8;

    /**
     * @return list<Documento>
     *
     * @throws ArquivoIlegivel
     */
    public function extrair(string $caminho, string $nome): array
    {
        $temporaria = storage_path('framework/cache/edital-'.Str::uuid());
        File::ensureDirectoryExists($temporaria);
        try {
            $documentos = array_values(array_filter($this->abrir($caminho, $nome, $temporaria), fn (Documento $d) => $d->temTexto()));
        } finally {
            File::deleteDirectory($temporaria);
        }

        return $documentos ?: throw new ArquivoIlegivel('Nenhum texto encontrado, nem com OCR.');
    }

    /** @return list<Documento> */
    private function abrir(string $caminho, string $nome, string $temporaria, bool $dentroDeZip = false): array
    {
        $inicio = (string) file_get_contents($caminho, length: 1024);

        return match (true) {
            str_contains($inicio, '%PDF-') => [$this->pdf($caminho, $nome, $temporaria)],
            str_starts_with($inicio, "PK\x03\x04") => $this->pacote($caminho, $nome, $temporaria, $dentroDeZip),
            str_starts_with($inicio, '{\rtf'), str_starts_with($inicio, "\xD0\xCF\x11\xE0") => [new Documento($nome, [$this->rodar(['catdoc', '-scp1252', '-dutf-8', '-w', $caminho], 60)], false)],
            default => throw new ArquivoIlegivel('Formato não suportado.'),
        };
    }

    private function pdf(string $caminho, string $nome, string $temporaria): Documento
    {
        $limite = config('radar.editais.max_paginas');
        $total = preg_match('/^Pages:\s+(\d+)/m', $this->rodar(['pdfinfo', $caminho], 30), $m) ? (int) $m[1] : 0;
        $lidas = min($total, $limite);
        $texto = $lidas ? $this->rodar(['pdftotext', '-enc', 'UTF-8', '-l', (string) $lidas, $caminho, '-'], 120) : '';
        $paginas = array_slice(array_pad(explode("\f", $texto), $lidas, ''), 0, $lidas);

        $ocr = 0;
        $semTexto = $total - $lidas;
        foreach ($paginas as $i => $pagina) {
            if (mb_strlen((string) preg_replace('/\s/u', '', $pagina)) >= self::MINIMO_POR_PAGINA) {
                continue;
            }
            $lida = $ocr < config('radar.editais.max_paginas_ocr') ? $this->ocr($caminho, $i + 1, $temporaria) : null;
            if ($lida === null) {
                $semTexto++;

                continue;
            }
            $ocr++;
            $paginas[$i] = $lida;
        }

        return new Documento($nome, $paginas, true, $ocr, $semTexto);
    }

    /** null quando a página não pôde ser lida: uma página ruim não derruba o documento. */
    private function ocr(string $pdf, int $pagina, string $temporaria): ?string
    {
        $imagem = "{$temporaria}/pagina";
        try {
            // A dimensão máxima evita que uma página gigante consuma toda a memória.
            $this->rodar(['pdftoppm', '-f', (string) $pagina, '-l', (string) $pagina, '-singlefile', '-gray', '-scale-to', '2400', '-png', $pdf, $imagem], 45);

            return $this->rodar(['tesseract', "{$imagem}.png", '-', '-l', 'por'], 60);
        } catch (ArquivoIlegivel) {
            return null;
        } finally {
            File::delete("{$imagem}.png");
        }
    }

    /** @return list<Documento> */
    private function pacote(string $caminho, string $nome, string $temporaria, bool $dentroDeZip): array
    {
        $zip = new ZipArchive;
        if ($zip->open($caminho, ZipArchive::RDONLY) !== true) {
            throw new ArquivoIlegivel('Arquivo compactado corrompido.');
        }
        try {
            foreach (['word/document.xml' => '</w:p>', 'content.xml' => '</text:p>'] as $entrada => $paragrafo) {
                if ($zip->locateName($entrada) !== false) {
                    $xml = (string) file_get_contents($this->copiar($zip, (int) $zip->locateName($entrada), $temporaria));
                    // Só marcações removidas: o XML não é interpretado, então não há entidades externas.
                    $texto = html_entity_decode(strip_tags(str_replace([$paragrafo, '<w:tab/>', '<w:br/>'], [$paragrafo."\n", ' ', "\n"], $xml)), ENT_QUOTES | ENT_XML1, 'UTF-8');

                    return [new Documento($nome, [$this->limpar($texto)], false)];
                }
            }
            if ($dentroDeZip) {
                throw new ArquivoIlegivel('Compactado dentro de compactado.');
            }

            return $this->documentosDoZip($zip, $temporaria);
        } finally {
            $zip->close();
        }
    }

    /** @return list<Documento> */
    private function documentosDoZip(ZipArchive $zip, string $temporaria): array
    {
        $entradas = [];
        for ($i = 0; $i < min($zip->numFiles, self::MAX_ENTRADAS_ZIP); $i++) {
            $nome = basename(str_replace('\\', '/', mb_scrub((string) $zip->getNameIndex($i))));
            if (preg_match('/\.(pdf|docx?|odt|rtf)$/i', $nome)) {
                $entradas[] = ['indice' => $i, 'nome' => $nome];
            }
        }

        $documentos = [];
        foreach (SelecaoDeArquivos::escolher($entradas, fn (array $e) => SelecaoDeArquivos::prioridade(null, $e['nome']), self::MAX_DOCUMENTOS_ZIP) as $entrada) {
            try {
                $copia = $this->copiar($zip, $entrada['indice'], $temporaria);
                array_push($documentos, ...$this->abrir($copia, $entrada['nome'], $temporaria, true));
                File::delete($copia);
            } catch (ArquivoIlegivel) {
                continue; // Os outros documentos do pacote ainda valem.
            }
        }

        return $documentos;
    }

    /** Copia uma entrada para um nome nosso, contando os bytes de verdade: o tamanho declarado no ZIP pode mentir. */
    private function copiar(ZipArchive $zip, int $indice, string $temporaria): string
    {
        $limite = config('radar.editais.max_bytes');
        $origem = $zip->getStreamIndex($indice);
        if ($origem === false) {
            throw new ArquivoIlegivel('Entrada protegida ou corrompida.');
        }
        $destino = "{$temporaria}/entrada-{$indice}";
        $arquivo = fopen($destino, 'wb') ?: throw new ArquivoIlegivel('Sem espaço para abrir o arquivo.');
        $bytes = stream_copy_to_stream($origem, $arquivo, $limite + 1);
        fclose($arquivo);
        fclose($origem);
        if ($bytes === false || $bytes > $limite) {
            File::delete($destino);
            throw new ArquivoIlegivel('Documento grande demais dentro do compactado.');
        }

        return $destino;
    }

    /** @param list<string> $comando */
    private function rodar(array $comando, int $segundos): string
    {
        try {
            $resultado = Process::timeout($segundos)->run($comando);
        } catch (ProcessTimedOutException) {
            throw new ArquivoIlegivel("A leitura passou de {$segundos} segundos.");
        }
        if ($resultado->failed()) {
            throw new ArquivoIlegivel(str_contains($resultado->errorOutput(), 'password') ? 'O arquivo é protegido por senha.' : 'O arquivo está corrompido ou fora do padrão.');
        }

        return $this->limpar($resultado->output());
    }

    /** O PostgreSQL recusa o caractere nulo e texto que não seja UTF-8. Alguns PDFs separam palavras com espaço de largura zero. */
    private function limpar(string $texto): string
    {
        return (string) preg_replace(['/[\x{200B}-\x{200D}\x{2060}\x{FEFF}]+/u', '/\x{00AD}/u'], [' ', ''], str_replace("\0", '', mb_scrub($texto, 'UTF-8')));
    }
}
