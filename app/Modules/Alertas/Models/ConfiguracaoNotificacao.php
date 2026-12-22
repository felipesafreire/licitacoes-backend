<?php

namespace App\Modules\Alertas\Models;

use App\Modules\Empresas\Models\Empresa;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/** @property list<string> $emails */
class ConfiguracaoNotificacao extends Model
{
    protected $table = 'configuracoes_notificacao';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['emails' => 'array', 'email_ativo' => 'boolean', 'lembretes' => 'boolean', 'alerta_imediato' => 'boolean', 'resumo_diario' => 'boolean'];
    }

    /** @return Collection<int, self> das empresas ativas com a opção ligada */
    public static function ligadas(string $opcao): Collection
    {
        return self::where($opcao, true)->whereIn('empresa_id', Empresa::where('ativa', true)->select('id'))->get();
    }

    public static function daEmpresa(int $empresaId): self
    {
        return self::firstOrCreate(['empresa_id' => $empresaId], [
            'email_ativo' => false, 'emails' => [], 'lembretes' => true,
            'alerta_imediato' => true, 'resumo_diario' => true,
        ]);
    }
}
