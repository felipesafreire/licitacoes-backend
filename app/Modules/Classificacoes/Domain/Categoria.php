<?php

namespace App\Modules\Classificacoes\Domain;

enum Categoria: string
{
    case SobMedida = 'desenvolvimento_sob_medida';
    case Site = 'site_portal_hospedagem';
    case Saas = 'saas_aluguel';
    case Revenda = 'revenda_licenca';
    case Outros = 'outros';

    public function nome(): string
    {
        return match ($this) {
            self::SobMedida => 'Desenvolvimento sob medida',
            self::Site => 'Site, portal e hospedagem',
            self::Saas => 'Aluguel de sistema',
            self::Revenda => 'Revenda de licença',
            self::Outros => 'Outros',
        };
    }
}
