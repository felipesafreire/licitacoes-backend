<?php

namespace App\Modules\Participacoes\Domain;

enum Etapa: string
{
    case Preparando = 'preparando';
    case Enviada = 'enviada';
    case Ganha = 'ganha';
    case Perdida = 'perdida';
    case Desistencia = 'desistencia';
}
