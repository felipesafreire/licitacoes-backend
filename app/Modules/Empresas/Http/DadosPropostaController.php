<?php

namespace App\Modules\Empresas\Http;

use App\Modules\Empresas\Models\Empresa;
use App\Support\CpfCnpj;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Dados da empresa que saem impressos na proposta e nas declarações. */
final class DadosPropostaController
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->formatar($request->user()->empresa)]);
    }

    public function update(Request $request): JsonResponse
    {
        $request->merge(['cnpj' => CpfCnpj::limpar($request->input('cnpj')), 'representante_cpf' => CpfCnpj::limpar($request->input('representante_cpf'))]);
        $texto = ['required', 'string', 'max:255'];
        $opcional = ['nullable', 'string', 'max:255'];
        $dados = $request->validate([
            'razao_social' => $texto,
            'cnpj' => ['required', 'string', fn (string $a, string $v, Closure $falha) => CpfCnpj::cnpjValido($v) || $falha('Este CNPJ não é válido.')],
            'porte' => ['required', 'in:me,epp,demais'],
            'endereco' => $texto,
            'cidade' => $texto,
            'uf' => ['required', 'string', 'regex:/^[A-Z]{2}$/'],
            'cep' => ['required', 'string', 'regex:/^\d{5}-?\d{3}$/'],
            'telefone' => ['required', 'string', 'max:30'],
            'email' => ['required', 'email', 'max:255'],
            'representante_nome' => $texto,
            'representante_cpf' => ['required', 'string', fn (string $a, string $v, Closure $falha) => CpfCnpj::cpfValido($v) || $falha('Este CPF não é válido.')],
            'representante_cargo' => $texto,
            'banco' => $opcional,
            'agencia' => ['nullable', 'string', 'max:20'],
            'conta' => ['nullable', 'string', 'max:30'],
        ]);
        $empresa = $request->user()->empresa;
        $empresa->forceFill(['dados_proposta' => $dados])->save();

        return response()->json(['data' => $this->formatar($empresa)]);
    }

    /** @return array{preenchido: bool, dados: array<string, string|null>|null} */
    private function formatar(Empresa $empresa): array
    {
        return ['preenchido' => $empresa->dados_proposta !== null, 'dados' => $empresa->dados_proposta];
    }
}
