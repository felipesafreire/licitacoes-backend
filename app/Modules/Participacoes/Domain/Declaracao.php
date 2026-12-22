<?php

namespace App\Modules\Participacoes\Domain;

/** Declarações mais pedidas em licitações da Lei 14.133/2021. Quem assina escolhe: declarar algo falso é crime. */
enum Declaracao: string
{
    case Habilitacao = 'habilitacao';
    case CustosTrabalhistas = 'custos_trabalhistas';
    case ReservaCargos = 'reserva_cargos';
    case Menor = 'menor';
    case SemImpedimento = 'sem_impedimento';
    case PropostaIndependente = 'proposta_independente';
    case TrabalhoDegradante = 'trabalho_degradante';
    case MeEpp = 'me_epp';

    public function titulo(): string
    {
        return match ($this) {
            self::Habilitacao => 'Atende aos requisitos de habilitação',
            self::CustosTrabalhistas => 'O preço cobre os custos trabalhistas',
            self::ReservaCargos => 'Cumpre a reserva de cargos',
            self::Menor => 'Não emprega menores em situação proibida',
            self::SemImpedimento => 'Não tem impedimento para contratar com o governo',
            self::PropostaIndependente => 'Fez a proposta sem combinar com concorrentes',
            self::TrabalhoDegradante => 'Não usa trabalho degradante ou forçado',
            self::MeEpp => 'É microempresa ou empresa de pequeno porte',
        };
    }

    public function texto(): string
    {
        return match ($this) {
            self::Habilitacao => 'Atende plenamente aos requisitos de habilitação previstos no edital e responde pela veracidade das informações prestadas, nos termos do art. 63, inciso I, da Lei nº 14.133/2021.',
            self::CustosTrabalhistas => 'Sua proposta econômica compreende a integralidade dos custos para atendimento dos direitos trabalhistas assegurados na Constituição Federal, nas leis trabalhistas, nas normas infralegais, nas convenções coletivas de trabalho e nos termos de ajustamento de conduta vigentes na data de entrega da proposta, nos termos do art. 63, § 1º, da Lei nº 14.133/2021.',
            self::ReservaCargos => 'Cumpre as exigências de reserva de cargos para pessoa com deficiência e para reabilitado da Previdência Social, previstas em lei e em outras normas específicas, nos termos do art. 63, inciso IV, da Lei nº 14.133/2021.',
            self::Menor => 'Não emprega menor de dezoito anos em trabalho noturno, perigoso ou insalubre e não emprega menor de dezesseis anos, salvo na condição de aprendiz, a partir de quatorze anos, nos termos do art. 7º, inciso XXXIII, da Constituição Federal e do art. 68, inciso VI, da Lei nº 14.133/2021.',
            self::SemImpedimento => 'Não se enquadra nas vedações do art. 14 da Lei nº 14.133/2021, não está impedida de licitar ou contratar com a Administração Pública nem declarada inidônea, e comunicará qualquer fato posterior que altere esta condição.',
            self::PropostaIndependente => 'Elaborou esta proposta de forma independente, sem informar, discutir ou combinar seu conteúdo com outro participante, potencial ou de fato, deste certame.',
            self::TrabalhoDegradante => 'Não possui, em sua cadeia produtiva, empregados executando trabalho degradante ou forçado, nos termos do art. 1º, incisos III e IV, e do art. 5º, inciso III, da Constituição Federal.',
            self::MeEpp => 'Enquadra-se como microempresa ou empresa de pequeno porte, nos termos do art. 3º da Lei Complementar nº 123/2006, não incorre nas vedações do § 4º desse artigo e, no ano-calendário de realização desta licitação, não celebrou contratos com a Administração Pública cujos valores somados extrapolem a receita bruta máxima admitida para enquadramento como empresa de pequeno porte, nos termos do art. 4º, § 2º, da Lei nº 14.133/2021.',
        };
    }
}
