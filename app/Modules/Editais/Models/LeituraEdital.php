<?php

namespace App\Modules\Editais\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property list<array{campo: string, valor: string|null, detalhe: string|null, trecho: string, documento: string, pagina: int|null}> $achados
 * @property list<array{tipo: string, trecho: string, documento: string, pagina: int|null}> $documentos_exigidos
 */
class LeituraEdital extends Model
{
    public const string OK = 'ok';

    public const string SEM_TEXTO = 'sem_texto';

    protected $table = 'leituras_edital';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['achados' => 'array', 'documentos_exigidos' => 'array'];
    }
}
