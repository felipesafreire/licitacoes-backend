<?php

namespace App\Modules\Editais\Http;

use App\Modules\Contratacoes\Models\Arquivo;
use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Editais\Application\Jobs\LerEdital;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class EditalController
{
    /** Lê os arquivos que faltam e tenta de novo os que falharam. */
    public function ler(Contratacao $contratacao): JsonResponse
    {
        abort_unless($contratacao->arquivos()->exists(), 409, 'Os arquivos desta licitação ainda não foram encontrados no PNCP.');
        $contratacao->arquivos()->where('leitura', Arquivo::FALHOU)->update(['leitura' => null]);
        LerEdital::dispatch($contratacao->id);

        return response()->json(['message' => 'Leitura iniciada.'], 202);
    }

    public function baixar(Arquivo $arquivo): StreamedResponse
    {
        abort_unless($arquivo->caminho && Storage::disk('local')->exists($arquivo->caminho), 404);

        // Sempre como anexo: o arquivo é de terceiros e não pode ser aberto na origem do sistema.
        return Storage::disk('local')->download($arquivo->caminho, $arquivo->documentos()->value('nome') ?? $arquivo->titulo, [
            'Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
