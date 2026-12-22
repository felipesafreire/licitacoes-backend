<?php

namespace App\Modules\Participacoes\Domain;

/** Documentos de habilitação mais comuns (Lei 14.133/2021, arts. 62 a 69). */
enum TipoDocumento: string
{
    case ContratoSocial = 'contrato_social';
    case Cnpj = 'cnpj';
    case Sicaf = 'sicaf';
    case CndFederal = 'cnd_federal';
    case CndEstadual = 'cnd_estadual';
    case CndMunicipal = 'cnd_municipal';
    case Fgts = 'fgts';
    case Cndt = 'cndt';
    case Falencia = 'falencia';
    case Balanco = 'balanco';
    case Atestado = 'atestado';
    case RegistroConselho = 'registro_conselho';
    case DeclaracaoMenor = 'declaracao_menor';
    case Outro = 'outro';

    public function nome(): string
    {
        return match ($this) {
            self::ContratoSocial => 'Contrato social ou ato constitutivo',
            self::Cnpj => 'Comprovante de inscrição no CNPJ',
            self::Sicaf => 'Registro no SICAF',
            self::CndFederal => 'Certidão de regularidade federal (tributos e dívida ativa)',
            self::CndEstadual => 'Certidão de regularidade estadual',
            self::CndMunicipal => 'Certidão de regularidade municipal',
            self::Fgts => 'Certificado de regularidade do FGTS (CRF)',
            self::Cndt => 'Certidão negativa de débitos trabalhistas (CNDT)',
            self::Falencia => 'Certidão negativa de falência',
            self::Balanco => 'Balanço patrimonial',
            self::Atestado => 'Atestado de capacidade técnica',
            self::RegistroConselho => 'Registro em conselho profissional',
            self::DeclaracaoMenor => 'Declaração de que não emprega menores',
            self::Outro => 'Outro',
        };
    }

    /**
     * Pontos de partida quando o edital não foi lido: identidade e regularidade, que a lei pede em geral.
     *
     * @return list<self>
     */
    public static function padrao(): array
    {
        return [self::ContratoSocial, self::Cnpj, self::CndFederal, self::CndEstadual, self::CndMunicipal, self::Fgts, self::Cndt, self::DeclaracaoMenor];
    }
}
