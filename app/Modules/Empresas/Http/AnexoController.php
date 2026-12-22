<?php

namespace App\Modules\Empresas\Http;

use App\Modules\Empresas\Application\Anexos;
use App\Modules\Empresas\Models\Atestado;
use App\Modules\Participacoes\Models\DocumentoEmpresa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Arquivos de documentos e atestados. A rota só aceita esses dois tipos. */
final class AnexoController
{
    public function __construct(private readonly Anexos $anexos) {}

    public function baixar(Request $request, string $tipo, int $id): StreamedResponse
    {
        $dono = $this->dono($request, $tipo, $id);
        abort_unless($dono->arquivo_caminho && Storage::disk('local')->exists($dono->arquivo_caminho), 404);

        return Storage::disk('local')->download($dono->arquivo_caminho, $dono->arquivo_nome, [
            'Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function guardar(Request $request, string $tipo, int $id): JsonResponse
    {
        $dono = $this->dono($request, $tipo, $id);
        // "mimes" olha o conteúdo do arquivo, não a extensão enviada.
        $request->validate(['arquivo' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240']]);
        $this->anexos->guardar($dono, $request->file('arquivo'));

        return response()->json(['data' => ['arquivo' => $dono->arquivo_nome]]);
    }

    public function remover(Request $request, string $tipo, int $id): Response
    {
        $this->anexos->remover($this->dono($request, $tipo, $id));

        return response()->noContent();
    }

    private function dono(Request $request, string $tipo, int $id): DocumentoEmpresa|Atestado
    {
        $consulta = $tipo === 'documentos' ? DocumentoEmpresa::query() : Atestado::query();

        return $consulta->where('empresa_id', $request->user()->empresa_id)->findOrFail($id);
    }
}
