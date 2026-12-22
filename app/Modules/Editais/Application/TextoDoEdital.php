<?php

namespace App\Modules\Editais\Application;

use App\Modules\Contratacoes\Models\Arquivo;
use App\Modules\Editais\Domain\Documento;
use App\Modules\Editais\Domain\SelecaoDeArquivos;
use App\Modules\Editais\Domain\Trechos;
use App\Modules\Editais\Models\DocumentoLido;

final class TextoDoEdital
{
    /** @return list<Documento> do mais importante para o menos: é a ordem em que a IA e as regras leem */
    public function documentos(int $contratacaoId): array
    {
        $arquivos = Arquivo::with('documentos')->where('contratacao_id', $contratacaoId)->where('leitura', Arquivo::LIDO)->orderBy('sequencial')->get()
            ->sortBy(fn (Arquivo $a) => SelecaoDeArquivos::prioridade($a->tipo, $a->titulo) ?? PHP_INT_MAX);

        return array_values($arquivos->flatMap(fn (Arquivo $a) => $a->documentos)->map(fn (DocumentoLido $d) => $d->documento())->all());
    }

    public function trechos(int $contratacaoId): Trechos
    {
        return new Trechos($this->documentos($contratacaoId));
    }
}
