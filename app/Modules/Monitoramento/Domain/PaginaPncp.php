<?php

namespace App\Modules\Monitoramento\Domain;

final readonly class PaginaPncp
{
    /** @param list<array<string, mixed>> $registros */
    public function __construct(public array $registros, public int $totalPaginas) {}
}
