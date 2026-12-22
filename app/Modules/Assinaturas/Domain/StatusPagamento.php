<?php

namespace App\Modules\Assinaturas\Domain;

enum StatusPagamento: string
{
    case Pendente = 'pendente';
    case Vencido = 'vencido';
    case Pago = 'pago';
    case Contestado = 'contestado';
    case Estornado = 'estornado';
    case Cancelado = 'cancelado';

    /** Avisos podem chegar fora de ordem: um "pendente" atrasado não desfaz um pagamento. */
    public function podeVirar(self $novo): bool
    {
        return match ($this) {
            self::Pago => in_array($novo, [self::Pago, self::Contestado, self::Estornado], true),
            self::Contestado => in_array($novo, [self::Contestado, self::Pago, self::Estornado], true),
            self::Estornado => false,
            default => true,
        };
    }
}
