<?php

namespace App\Modules\Alertas\Models;

use Illuminate\Database\Eloquent\Model;

/** @property list<string> $emails */
class ConfiguracaoNotificacao extends Model
{
    protected $table = 'configuracoes_notificacao';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['emails' => 'array', 'email_ativo' => 'boolean', 'telegram_ativo' => 'boolean', 'alerta_imediato' => 'boolean', 'resumo_diario' => 'boolean'];
    }

    public static function daEmpresa(int $empresaId): self
    {
        return self::firstOrCreate(['empresa_id' => $empresaId], [
            'email_ativo' => false, 'emails' => [], 'telegram_ativo' => false, 'telegram_chat_id' => null,
            'alerta_imediato' => true, 'resumo_diario' => true,
        ]);
    }
}
