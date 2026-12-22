<?php

namespace App\Modules\Editais\Models;

use App\Modules\Editais\Domain\Documento;
use Illuminate\Database\Eloquent\Model;

/** @property list<string> $paginas */
class DocumentoLido extends Model
{
    protected $table = 'documentos_lidos';

    protected $guarded = [];

    protected $hidden = ['paginas'];

    protected function casts(): array
    {
        return ['paginas' => 'array', 'paginado' => 'boolean'];
    }

    public function documento(): Documento
    {
        return new Documento($this->nome, $this->paginas, $this->paginado, $this->paginas_ocr, $this->paginas_sem_texto);
    }
}
