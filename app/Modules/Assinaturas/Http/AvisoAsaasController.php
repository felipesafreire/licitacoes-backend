<?php

namespace App\Modules\Assinaturas\Http;

use App\Modules\Assinaturas\Application\RegistrarCobranca;
use App\Modules\Assinaturas\Infrastructure\AsaasGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** O Asaas só considera entregue o aviso respondido com 200; em qualquer outro caso ele repete. */
final class AvisoAsaasController
{
    public function __invoke(Request $request, RegistrarCobranca $registrar): JsonResponse
    {
        $esperado = (string) config('radar.asaas.token_aviso');
        abort_unless($esperado !== '' && hash_equals($esperado, (string) $request->header('asaas-access-token')), 401);

        $pagamento = $request->input('payment');
        if (is_array($pagamento) && $cobranca = AsaasGateway::converter([...$pagamento, 'deleted' => $request->input('event') === 'PAYMENT_DELETED'])) {
            $registrar->executar($cobranca);
        }

        return response()->json(['received' => true]);
    }
}
