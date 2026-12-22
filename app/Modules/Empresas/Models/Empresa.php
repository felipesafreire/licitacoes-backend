<?php

namespace App\Modules\Empresas\Models;

use Database\Factories\EmpresaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Empresa extends Model
{
    /** @use HasFactory<EmpresaFactory> */
    use HasFactory;

    protected $fillable = ['nome'];

    protected static function newFactory(): EmpresaFactory
    {
        return EmpresaFactory::new();
    }
}
