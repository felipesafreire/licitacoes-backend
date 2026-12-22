<?php

namespace App\Modules\Classificacoes\Domain;

interface ClassificadorIA
{
    public function versaoPrompt(): string;

    /** @throws IaIndisponivel quando vale tentar de novo mais tarde */
    public function classificar(string $texto, string $modelo): RespostaIa;
}
