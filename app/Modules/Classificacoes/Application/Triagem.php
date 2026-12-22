<?php

namespace App\Modules\Classificacoes\Application;

use App\Modules\Classificacoes\Domain\FiltroDeterministico;
use App\Modules\Classificacoes\Domain\ResultadoTriagem;
use App\Modules\Classificacoes\Models\RegraClassificacao;

/** Aplica o filtro com as regras do banco. Resolvida como "scoped": relê as regras a cada job. */
final class Triagem
{
    private ?FiltroDeterministico $filtro = null;

    public function avaliar(string $texto): ResultadoTriagem
    {
        $this->filtro ??= new FiltroDeterministico(
            RegraClassificacao::where('ativo', true)->orderBy('id')->get(['grupo', 'termo', 'peso'])->toArray(),
        );

        return $this->filtro->avaliar($texto);
    }
}
