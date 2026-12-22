<?php

namespace App\Modules\Empresas\Http;

use App\Modules\Assinaturas\Application\GerirAssinatura;
use App\Modules\Empresas\Application\CriarEmpresa;
use App\Modules\Empresas\Models\Empresa;
use App\Modules\PerfisDeBusca\Application\RecalcularScores;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Só para o operador da instalação. */
final class EmpresaController
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Empresa::with('plano')->withCount('usuarios')->orderBy('nome')->get()->map($this->formatar(...))]);
    }

    public function store(Request $request, CriarEmpresa $criar): JsonResponse
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:255', 'unique:empresas,nome'],
            'admin_nome' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'admin_senha' => ['required', 'string', 'min:12', 'max:200'],
        ]);
        $empresa = $criar->executar(new Empresa(['nome' => $dados['nome']]), ['nome' => $dados['admin_nome'], 'email' => $dados['admin_email'], 'senha' => $dados['admin_senha']]);

        return response()->json(['data' => $this->formatar($empresa->refresh()->load('plano')->loadCount('usuarios'))], 201);
    }

    public function update(Request $request, Empresa $empresa, GerirAssinatura $assinatura): JsonResponse
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:255', Rule::unique('empresas', 'nome')->ignore($empresa)],
            'ativa' => ['required', 'boolean'],
            'plano_id' => ['sometimes', 'nullable', 'integer', 'exists:planos,id'],
            'acesso_ate' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);
        if ($empresa->id === $request->user()->empresa_id && ! $dados['ativa']) {
            throw ValidationException::withMessages(['ativa' => 'Você não pode desativar a própria empresa.']);
        }
        $tinhaAcesso = $empresa->ativa && $empresa->acessoEmDia();
        if (! $dados['ativa'] && $empresa->gateway_assinatura) {
            $assinatura->cancelar($empresa); // Antes de desativar: se falhar, ninguém fica pagando sem acesso.
        }
        $empresa->update($dados);
        if (! $tinhaAcesso && $empresa->ativa && $empresa->acessoEmDia()) {
            RecalcularScores::dispatch(); // Sem acesso, ela não recebeu notas.
        }

        return response()->json(['data' => $this->formatar($empresa->load('plano')->loadCount('usuarios'))]);
    }

    /** @return array{id: int, nome: string, ativa: bool, usuarios: int, plano_id: int|null, plano: string|null, acesso_ate: string|null, recorrente: bool} */
    private function formatar(Empresa $e): array
    {
        return ['id' => $e->id, 'nome' => $e->nome, 'ativa' => $e->ativa, 'usuarios' => (int) $e->getAttribute('usuarios_count'),
            'plano_id' => $e->plano_id, 'plano' => $e->plano?->nome, 'acesso_ate' => $e->acesso_ate?->toDateString(), 'recorrente' => $e->gateway_assinatura !== null];
    }
}
