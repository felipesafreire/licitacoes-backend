<?php

namespace App\Modules\Monitoramento\Domain;

final readonly class ChaveCompra
{
    public function __construct(public string $cnpj, public int $ano, public int $sequencial) {}
}
