<?php

namespace App\Modules\Participacoes\Http;

use App\Modules\Empresas\Application\Anexos;
use App\Modules\Participacoes\Domain\TipoDocumento;
use App\Modules\Participacoes\Models\DocumentoEmpresa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class DocumentoController
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => DocumentoEmpresa::where('empresa_id', $request->user()->empresa_id)->orderByRaw('validade asc nulls last')->orderBy('id')->get()->map($this->formatar(...)),
            'tipos' => array_map(fn (TipoDocumento $t) => ['valor' => $t->value, 'nome' => $t->nome()], TipoDocumento::cases()),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $documento = DocumentoEmpresa::create($this->validar($request) + ['empresa_id' => $request->user()->empresa_id]);

        return response()->json(['data' => $this->formatar($documento->refresh())], 201);
    }

    public function update(Request $request, DocumentoEmpresa $documento): JsonResponse
    {
        $this->conferirDono($request, $documento);
        $documento->update($this->validar($request));

        return response()->json(['data' => $this->formatar($documento)]);
    }

    public function destroy(Request $request, DocumentoEmpresa $documento, Anexos $anexos): Response
    {
        $this->conferirDono($request, $documento);
        $anexos->remover($documento);
        $documento->delete();

        return response()->noContent();
    }

    private function conferirDono(Request $request, DocumentoEmpresa $documento): void
    {
        abort_unless($documento->empresa_id === $request->user()->empresa_id, 404);
    }

    /** @return array<string, mixed> */
    private function validar(Request $request): array
    {
        return $request->validate([
            'tipo' => ['required', Rule::enum(TipoDocumento::class)],
            'descricao' => ['nullable', 'required_if:tipo,outro', 'string', 'max:255'],
            'validade' => ['nullable', 'date_format:Y-m-d'],
        ]);
    }

    /** @return array{id: int, tipo: string, nome: string, descricao: string|null, validade: string|null, situacao: string, arquivo: string|null} */
    private function formatar(DocumentoEmpresa $d): array
    {
        return ['id' => $d->id, 'tipo' => $d->tipo->value, 'nome' => $d->nome(), 'descricao' => $d->descricao, 'validade' => $d->validade?->toDateString(), 'situacao' => $d->situacao(), 'arquivo' => $d->arquivo_nome];
    }
}
