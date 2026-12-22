<?php

namespace App\Modules\Participacoes\Models;

use App\Modules\Participacoes\Domain\TipoDocumento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property TipoDocumento $tipo
 * @property ?Carbon $validade
 * @property ?string $arquivo_caminho
 * @property ?string $arquivo_nome
 */
class DocumentoEmpresa extends Model
{
    protected $table = 'documentos_empresa';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['tipo' => TipoDocumento::class, 'validade' => 'date'];
    }

    public function nome(): string
    {
        return $this->descricao ?: $this->tipo->nome();
    }

    /** Vale até o fim do dia da validade. */
    public function situacao(?Carbon $naData = null): string
    {
        return match (true) {
            $this->validade === null => 'valido',
            $this->validade->lt(today()) => 'vencido',
            $naData !== null && $this->validade->lt($naData->copy()->startOfDay()) => 'vence_antes',
            default => 'valido',
        };
    }
}
