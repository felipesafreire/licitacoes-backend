<?php

namespace App\Modules\Empresas\Application;

use App\Modules\Empresas\Models\Atestado;
use App\Modules\Participacoes\Models\DocumentoEmpresa;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Arquivo guardado junto de um documento ou atestado da empresa. */
final class Anexos
{
    /** Com 10 MB por arquivo, uma empresa ocupa no máximo 1 GB. */
    private const int MAXIMO_POR_EMPRESA = 100;

    public function guardar(DocumentoEmpresa|Atestado $dono, UploadedFile $arquivo): void
    {
        $antigo = $dono->arquivo_caminho;
        if (! $antigo && $this->total($dono->empresa_id) >= self::MAXIMO_POR_EMPRESA) {
            throw ValidationException::withMessages(['arquivo' => 'Sua empresa já guarda '.self::MAXIMO_POR_EMPRESA.' arquivos. Apague algum antes.']);
        }
        $caminho = $arquivo->store("empresas/{$dono->empresa_id}", 'local');
        abort_unless((bool) $caminho, 500, 'Não foi possível guardar o arquivo.');
        $dono->forceFill(['arquivo_caminho' => $caminho, 'arquivo_nome' => mb_substr($arquivo->getClientOriginalName(), -200)])->save();
        $this->apagarDoDisco($antigo);
    }

    public function remover(DocumentoEmpresa|Atestado $dono): void
    {
        $caminho = $dono->arquivo_caminho;
        $dono->forceFill(['arquivo_caminho' => null, 'arquivo_nome' => null])->save();
        $this->apagarDoDisco($caminho);
    }

    private function apagarDoDisco(?string $caminho): void
    {
        if ($caminho) {
            Storage::disk('local')->delete($caminho);
        }
    }

    private function total(int $empresaId): int
    {
        return DocumentoEmpresa::where('empresa_id', $empresaId)->whereNotNull('arquivo_caminho')->count()
            + Atestado::where('empresa_id', $empresaId)->whereNotNull('arquivo_caminho')->count();
    }
}
