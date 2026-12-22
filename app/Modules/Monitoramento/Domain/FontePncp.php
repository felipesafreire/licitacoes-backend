<?php

namespace App\Modules\Monitoramento\Domain;

/**
 * Todos os métodos lançam PncpIndisponivel (vale repetir), PncpRequisicaoInvalida ou PncpRespostaInvalida.
 */
interface FontePncp
{
    public function consultar(Consulta $consulta): PaginaPncp;

    /** @return list<array<string, mixed>> */
    public function itens(ChaveCompra $chave): array;

    /** @return list<array<string, mixed>> */
    public function arquivos(ChaveCompra $chave): array;
}
