<?php

namespace App\Modules\PerfisDeBusca\Domain;

final readonly class Score
{
    /** @param array<string, float> $parcelas */
    public function __construct(public int $total, public array $parcelas) {}
}
