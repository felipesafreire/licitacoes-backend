<?php

namespace App\Modules\Assinaturas\Http;

use App\Modules\Assinaturas\Application\GerirAssinatura;
use App\Modules\Assinaturas\Domain\GatewayDeCobranca;
use App\Modules\Assinaturas\Models\Pagamento;
use App\Modules\Assinaturas\Models\Plano;
use App\Modules\Empresas\Models\Empresa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AssinaturaController
{
    public function __construct(private readonly GatewayDeCobranca $gateway, private readonly GerirAssinatura $gerir) {}

    public function show(Request $request): JsonResponse
    {
        return $this->responder($request->user()->empresa);
    }

    public function store(Request $request): JsonResponse
    {
        $empresa = $request->user()->empresa;
        // CNPJ aceita letras desde 2026; quem confere o dígito é o gateway.
        $request->merge(['documento' => preg_replace('/[^0-9A-Z]/', '', mb_strtoupper((string) $request->input('documento'))) ?: null]);
        $dados = $request->validate([
            'plano_id' => ['required', 'integer', Rule::exists('planos', 'id')->where('ativo', true)],
            'documento' => [Rule::requiredIf(! $empresa->gateway_cliente), 'nullable', 'string', 'regex:/^(\d{11}|[0-9A-Z]{12}\d{2})$/'],
        ]);
        abort_unless($this->gateway->disponivel(), 409, 'O pagamento pela internet ainda não está ligado. Combine com quem administra o radar.');
        abort_if($empresa->acesso_ate === null, 409, 'Sua empresa já tem acesso sem prazo.');
        $plano = Plano::findOrFail($dados['plano_id']);
        if ($plano->limite_usuarios && $empresa->usuarios()->where('ativo', true)->count() > $plano->limite_usuarios) {
            throw ValidationException::withMessages(['plano_id' => "Este plano aceita até {$plano->limite_usuarios} pessoas. Desligue o acesso de alguém antes."]);
        }
        $this->gerir->assinar($empresa, $plano, $dados['documento'] ?? null, $request->user()->email);

        return $this->responder($empresa->refresh());
    }

    public function destroy(Request $request): JsonResponse
    {
        $empresa = $request->user()->empresa;
        $this->gerir->cancelar($empresa);

        return $this->responder($empresa->refresh());
    }

    private function responder(Empresa $e): JsonResponse
    {
        $e->load('plano');

        return response()->json(['data' => [
            'situacao' => match (true) {
                $e->acesso_ate === null => 'livre',
                ! $e->acessoEmDia() => 'vencida',
                $e->plano === null => 'teste',
                default => 'ativa',
            },
            'acesso_ate' => $e->acesso_ate?->toDateString(),
            'plano' => $e->plano?->only(['id', 'nome', 'preco', 'limite_usuarios']),
            'recorrente' => $e->gateway_assinatura !== null,
            'documento_informado' => $e->gateway_cliente !== null,
            'pagamento_online' => $this->gateway->disponivel(),
            'planos' => Plano::where('ativo', true)->orderBy('preco')->get(['id', 'nome', 'preco', 'limite_usuarios']),
            'pagamentos' => Pagamento::where('empresa_id', $e->id)->latest('vencimento')->latest('id')->limit(12)->get()->map(fn (Pagamento $p) => [
                'id' => $p->id,
                'status' => $p->status->value,
                'valor' => $p->valor,
                'vencimento' => $p->vencimento->toDateString(),
                'url' => $p->url && str_starts_with($p->url, 'https://') ? $p->url : null,
            ]),
        ]]);
    }
}
