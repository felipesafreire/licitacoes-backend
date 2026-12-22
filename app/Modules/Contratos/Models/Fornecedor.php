<?php

namespace App\Modules\Contratos\Models;

use Illuminate\Database\Eloquent\Model;

class Fornecedor extends Model
{
    protected $table = 'fornecedores';

    protected $guarded = [];

    /** CPF nunca sai completo da API. */
    public function documentoPublico(): string
    {
        return $this->tipo_pessoa === 'PF' ? '***.'.substr($this->documento, 3, 3).'.***-**' : $this->documento;
    }
}
