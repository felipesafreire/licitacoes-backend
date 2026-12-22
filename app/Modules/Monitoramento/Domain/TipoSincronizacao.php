<?php

namespace App\Modules\Monitoramento\Domain;

enum TipoSincronizacao: string
{
    case Publicacao = 'publicacao';
    case Atualizacao = 'atualizacao';
    case Proposta = 'proposta';
    case Contrato = 'contrato';

    public function caminho(): string
    {
        return $this === self::Contrato ? '/v1/contratos' : "/v1/contratacoes/{$this->value}";
    }

    public function tamanhoPagina(): int
    {
        return $this === self::Contrato ? 500 : 50;
    }

    public function exigeModalidade(): bool
    {
        return $this === self::Publicacao || $this === self::Atualizacao;
    }
}
