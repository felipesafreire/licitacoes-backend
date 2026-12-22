<?php

namespace App\Modules\Classificacoes\Domain;

enum Exigencia: string
{
    case Sim = 'sim';
    case Nao = 'nao';
    case NaoIdentificado = 'nao_identificado';
}
