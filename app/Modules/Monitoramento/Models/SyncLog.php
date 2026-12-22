<?php

namespace App\Modules\Monitoramento\Models;

use App\Modules\Monitoramento\Domain\TipoSincronizacao;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property TipoSincronizacao $tipo
 * @property Carbon $data_ref
 * @property ?Carbon $iniciado_em
 * @property ?Carbon $terminado_em
 */
class SyncLog extends Model
{
    public const string PENDENTE = 'pendente';

    public const string EXECUTANDO = 'executando';

    public const string CONCLUIDO = 'concluido';

    public const string FALHOU = 'falhou';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'tipo' => TipoSincronizacao::class,
            'data_ref' => 'date',
            'iniciado_em' => 'datetime',
            'terminado_em' => 'datetime',
        ];
    }
}
