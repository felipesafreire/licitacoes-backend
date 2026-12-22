<?php

namespace App\Modules\Assinaturas\Models;

use App\Modules\Assinaturas\Domain\StatusPagamento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property StatusPagamento $status
 * @property Carbon $vencimento
 * @property ?Carbon $pago_em
 */
class Pagamento extends Model
{
    protected $table = 'pagamentos';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['status' => StatusPagamento::class, 'valor' => 'float', 'vencimento' => 'date', 'pago_em' => 'date'];
    }
}
