<?php

namespace App\Modules\Editais\Domain;

final readonly class Documento
{
    /**
     * @param  list<string>  $paginas
     * @param  bool  $paginado  false quando o formato não guarda páginas (DOCX, ODT, DOC, RTF)
     */
    public function __construct(
        public string $nome,
        public array $paginas,
        public bool $paginado = true,
        public int $paginasOcr = 0,
        public int $paginasSemTexto = 0,
    ) {}

    public function temTexto(): bool
    {
        return trim(implode('', $this->paginas)) !== '';
    }
}
