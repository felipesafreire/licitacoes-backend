<?php

namespace App\Modules\Assinaturas\Http;

use App\Modules\Assinaturas\Domain\GatewayDeCobranca;
use App\Modules\Assinaturas\Models\ConfiguracaoComercial;
use App\Modules\Assinaturas\Models\Plano;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Planos e cadastro público. Só para o operador da instalação. */
final class ComercialController
{
    private const array CAMPOS = ['id', 'nome', 'preco', 'limite_usuarios', 'ativo'];

    public function __construct(private readonly GatewayDeCobranca $gateway) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => [
            ...ConfiguracaoComercial::atual()->only(['cadastro_aberto', 'dias_teste', 'url_termos']),
            'pagamento_online' => $this->gateway->disponivel(),
        ]]);
    }

    public function update(Request $request): JsonResponse
    {
        ConfiguracaoComercial::atual()->update($request->validate([
            'cadastro_aberto' => ['required', 'boolean'],
            'dias_teste' => ['required', 'integer', 'between:1,90'],
            'url_termos' => ['nullable', 'required_if_accepted:cadastro_aberto', 'url:http,https', 'max:500'],
        ]));

        return $this->show();
    }

    public function planos(): JsonResponse
    {
        return response()->json(['data' => Plano::orderBy('preco')->get(self::CAMPOS)]);
    }

    public function criarPlano(Request $request): JsonResponse
    {
        return response()->json(['data' => Plano::create($this->validar($request))->only(self::CAMPOS)], 201);
    }

    public function alterarPlano(Request $request, Plano $plano): JsonResponse
    {
        $plano->update($this->validar($request, $plano));

        return response()->json(['data' => $plano->only(self::CAMPOS)]);
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, ?Plano $plano = null): array
    {
        return $request->validate([
            'nome' => ['required', 'string', 'max:100', Rule::unique('planos', 'nome')->ignore($plano)],
            'preco' => ['required', 'numeric', 'decimal:0,2', 'between:1,99999'],
            'limite_usuarios' => ['present', 'nullable', 'integer', 'between:1,10000'],
            'ativo' => ['required', 'boolean'],
        ]);
    }
}
