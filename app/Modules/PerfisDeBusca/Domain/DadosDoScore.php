<?php

namespace App\Modules\PerfisDeBusca\Domain;

use App\Modules\Classificacoes\Domain\Categoria;
use App\Modules\Classificacoes\Domain\Exigencia;

final readonly class DadosDoScore
{
    public function __construct(
        public Categoria $categoria,
        public ?int $scoreIa,
        public bool $naRegiao,
        public bool $aceitaBrasilTodo,
        public bool $valorConhecido,
        public bool $valorNaFaixa,
        public ?float $horasAteEncerrar,
        public ?string $complexidade,
        public Exigencia $provaConceito,
        public Exigencia $registro,
        public Exigencia $presencial,
        public Exigencia $atestado,
        public bool $temAtestadoCompativel,
    ) {}
}
