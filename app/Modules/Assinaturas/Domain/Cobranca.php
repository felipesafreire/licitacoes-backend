<?php

namespace App\Modules\Assinaturas\Domain;

/** Uma cobrança como o gateway a informa. */
final readonly class Cobranca
{
    public function __construct(
        public string $id,
        public string $cliente,
        public StatusPagamento $status,
        public float $valor,
        public string $vencimento,
        public ?string $url,
    ) {}
}
