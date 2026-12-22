<?php

namespace App\Modules\Assinaturas\Infrastructure;

use App\Modules\Assinaturas\Domain\Cobranca;
use App\Modules\Assinaturas\Domain\FalhaNaCobranca;
use App\Modules\Assinaturas\Domain\GatewayDeCobranca;
use App\Modules\Assinaturas\Domain\StatusPagamento;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** API v3 do Asaas: https://docs.asaas.com. Conferida na documentação em 22/12/2026. */
final class AsaasGateway implements GatewayDeCobranca
{
    public function disponivel(): bool
    {
        return filled(config('radar.asaas.chave'));
    }

    public function criarCliente(string $nome, string $documento, string $email): string
    {
        return $this->chamar('POST', 'customers', ['name' => $nome, 'cpfCnpj' => $documento, 'email' => $email])['id'];
    }

    public function assinaturas(string $cliente): array
    {
        return array_column($this->chamar('GET', 'subscriptions', ['customer' => $cliente, 'status' => 'ACTIVE', 'limit' => 100])['data'], 'id');
    }

    public function assinar(string $cliente, string $descricao, float $valor, string $primeiroVencimento): string
    {
        return $this->chamar('POST', 'subscriptions', [
            'customer' => $cliente,
            // O cliente escolhe Pix, boleto ou cartão na página do Asaas: dado de cartão nunca passa por aqui.
            'billingType' => 'UNDEFINED',
            'value' => $valor,
            'nextDueDate' => $primeiroVencimento,
            'cycle' => 'MONTHLY',
            'description' => $descricao,
        ])['id'];
    }

    public function cancelar(string $assinatura): void
    {
        $this->chamar('DELETE', "subscriptions/{$assinatura}");
    }

    public function cobrancas(string $assinatura): array
    {
        return array_values(array_filter(array_map(self::converter(...), $this->chamar('GET', "subscriptions/{$assinatura}/payments", ['limit' => 100])['data'])));
    }

    /**
     * Cobrança avulsa, fora de assinatura, não libera acesso: devolve null.
     *
     * @param  array<string, mixed>  $p
     */
    public static function converter(array $p): ?Cobranca
    {
        if (empty($p['subscription']) || ! isset($p['id'], $p['customer'], $p['status'], $p['value'], $p['dueDate'])) {
            return null;
        }

        return new Cobranca($p['id'], $p['customer'], ($p['deleted'] ?? false) ? StatusPagamento::Cancelado : match ($p['status']) {
            // AWAITING_CHARGEBACK_REVERSAL: contestação vencida, falta só o repasse. Pedido de estorno ainda não é estorno.
            'RECEIVED', 'CONFIRMED', 'RECEIVED_IN_CASH', 'DUNNING_RECEIVED', 'AWAITING_CHARGEBACK_REVERSAL', 'REFUND_REQUESTED', 'REFUND_IN_PROGRESS' => StatusPagamento::Pago,
            'CHARGEBACK_REQUESTED', 'CHARGEBACK_DISPUTE' => StatusPagamento::Contestado,
            'REFUNDED' => StatusPagamento::Estornado,
            'OVERDUE', 'DUNNING_REQUESTED' => StatusPagamento::Vencido,
            default => StatusPagamento::Pendente,
        }, (float) $p['value'], $p['dueDate'], $p['invoiceUrl'] ?? null);
    }

    /**
     * Sem repetição automática: repetir uma criação poderia cobrar duas vezes.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function chamar(string $metodo, string $caminho, array $dados = []): array
    {
        try {
            $resposta = Http::baseUrl(config('radar.asaas.url'))->withHeaders(['access_token' => config('radar.asaas.chave')])
                ->withUserAgent('Laravel')->acceptJson()->connectTimeout(5)->timeout(20)
                ->send($metodo, $caminho, $dados === [] ? [] : [$metodo === 'GET' ? 'query' : 'json' => $dados]);
        } catch (ConnectionException $e) {
            report($e);
            throw new FalhaNaCobranca('O serviço de pagamento não respondeu. Tente de novo em alguns minutos.');
        }
        if ($resposta->status() === 400) {
            throw new FalhaNaCobranca($resposta->json('errors.0.description') ?? 'O serviço de pagamento recusou os dados.', recusada: true);
        }
        if (! $resposta->successful() || ! is_array($resposta->json())) {
            // Só o status: o corpo pode trazer dado pessoal do cliente.
            logger()->error('Asaas respondeu com erro.', ['status' => $resposta->status(), 'chamada' => "{$metodo} {$caminho}"]);
            throw new FalhaNaCobranca('O serviço de pagamento está com problemas. Tente de novo em alguns minutos.');
        }

        return $resposta->json();
    }
}
