<?php

namespace App\Modules\Classificacoes\Domain;

final readonly class ResultadoTriagem
{
    /** @param list<string> $termos */
    public function __construct(public bool $candidata, public Categoria $categoria, public array $termos) {}
}
