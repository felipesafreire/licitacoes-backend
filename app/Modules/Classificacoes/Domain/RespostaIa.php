<?php

namespace App\Modules\Classificacoes\Domain;

final readonly class RespostaIa
{
    /** @param array<mixed>|null $dados null quando a IA não devolveu JSON utilizável; o motivo vai em $problema */
    public function __construct(
        public ?array $dados,
        public string $modelo,
        public int $tokensEntrada,
        public int $tokensSaida,
        public ?string $problema = null,
    ) {}
}
