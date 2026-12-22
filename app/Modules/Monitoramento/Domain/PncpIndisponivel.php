<?php

namespace App\Modules\Monitoramento\Domain;

use RuntimeException;

final class PncpIndisponivel extends RuntimeException
{
    public function __construct(string $mensagem, public readonly int $esperarSegundos = 0)
    {
        parent::__construct($mensagem);
    }

    /** Segundos até a próxima tentativa: o que o PNCP pediu ou, sem isso, recuo exponencial. Com variação para não acordar todos juntos. */
    public function espera(int $tentativa): int
    {
        return ($this->esperarSegundos ?: min(600, 5 * 2 ** min($tentativa, 7))) + random_int(0, 10);
    }
}
