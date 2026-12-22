<?php

namespace App\Modules\Alertas\Models;

use Illuminate\Database\Eloquent\Model;

class AlertaEnviado extends Model
{
    protected $table = 'alertas_enviados';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['enviado_em' => 'datetime'];
    }
}
