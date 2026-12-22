<?php

namespace App\Modules\Monitoramento\Domain;

use RuntimeException;

final class PncpIndisponivel extends RuntimeException
{
    public function __construct(string $mensagem, public readonly int $esperarSegundos = 0)
    {
        parent::__construct($mensagem);
    }
}
