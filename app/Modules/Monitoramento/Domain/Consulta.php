<?php

namespace App\Modules\Monitoramento\Domain;

use Carbon\CarbonInterface;

final readonly class Consulta
{
    public function __construct(
        public TipoSincronizacao $tipo,
        public CarbonInterface $data,
        public ?int $modalidade,
        public int $pagina,
    ) {}
}
