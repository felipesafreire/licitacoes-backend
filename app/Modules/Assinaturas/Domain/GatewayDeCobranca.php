<?php

namespace App\Modules\Assinaturas\Domain;

/** Todos os métodos que chamam o gateway lançam FalhaNaCobranca. */
interface GatewayDeCobranca
{
    public function disponivel(): bool;

    /** @return string identificador do cliente no gateway */
    public function criarCliente(string $nome, string $documento, string $email): string;

    /** @return list<string> assinaturas ainda ativas do cliente */
    public function assinaturas(string $cliente): array;

    /** @return string identificador da assinatura mensal */
    public function assinar(string $cliente, string $descricao, float $valor, string $primeiroVencimento): string;

    public function cancelar(string $assinatura): void;

    /** @return list<Cobranca> as mais recentes */
    public function cobrancas(string $assinatura): array;
}
