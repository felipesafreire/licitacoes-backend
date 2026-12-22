<?php

namespace App\Modules\Empresas\Models;

use Database\Factories\EmpresaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Empresa extends Model
{
    /** @use HasFactory<EmpresaFactory> */
    use HasFactory;

    protected $fillable = ['nome', 'ativa'];

    protected function casts(): array
    {
        return ['ativa' => 'boolean'];
    }

    /** @return HasMany<User, $this> */
    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class);
    }

    protected static function newFactory(): EmpresaFactory
    {
        return EmpresaFactory::new();
    }
}
