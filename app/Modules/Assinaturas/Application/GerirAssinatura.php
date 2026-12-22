<?php

namespace App\Modules\Assinaturas\Application;

use App\Modules\Assinaturas\Domain\FalhaNaCobranca;
use App\Modules\Assinaturas\Domain\GatewayDeCobranca;
use App\Modules\Assinaturas\Models\Plano;
use App\Modules\Empresas\Models\Empresa;
use Closure;
use Illuminate\Support\Facades\Cache;

final class GerirAssinatura
{
    public function __construct(private readonly GatewayDeCobranca $gateway, private readonly RegistrarCobranca $registrar) {}

    /** Serve para assinar e para trocar de plano. A primeira cobrança vence quando acaba o acesso atual. */
    public function assinar(Empresa $empresa, Plano $plano, ?string $documento, string $email): void
    {
        $this->umPorVez($empresa, function () use ($empresa, $plano, $documento, $email) {
            if (! $empresa->gateway_cliente) {
                $empresa->update(['gateway_cliente' => $this->gateway->criarCliente($empresa->nome, (string) $documento, $email)]);
            }
            $this->encerrarAtuais($empresa);
            $vencimento = today()->max($empresa->acesso_ate)->toDateString();
            $assinatura = $this->gateway->assinar((string) $empresa->gateway_cliente, "Assinatura mensal, plano {$plano->nome}", $plano->preco, $vencimento);
            $empresa->update(['gateway_assinatura' => $assinatura, 'plano_id' => $plano->id]);
            try {
                $this->conferir($empresa);
            } catch (FalhaNaCobranca $e) {
                report($e); // A assinatura já vale; o aviso do gateway ou a conferência diária traz a cobrança.
            }
        });
    }

    public function cancelar(Empresa $empresa): void
    {
        $this->umPorVez($empresa, fn () => $empresa->gateway_cliente ? $this->encerrarAtuais($empresa) : null);
    }

    public function conferir(Empresa $empresa): void
    {
        foreach ($this->gateway->cobrancas((string) $empresa->gateway_assinatura) as $cobranca) {
            $this->registrar->executar($cobranca);
        }
    }

    /** Pergunta ao gateway em vez de confiar no banco: uma criação cuja resposta se perdeu também é encerrada. */
    private function encerrarAtuais(Empresa $empresa): void
    {
        foreach ($this->gateway->assinaturas((string) $empresa->gateway_cliente) as $id) {
            $this->gateway->cancelar($id);
        }
        $empresa->update(['gateway_assinatura' => null]);
    }

    private function umPorVez(Empresa $empresa, Closure $acao): void
    {
        Cache::lock("assinatura:{$empresa->id}", 180)->block(5, function () use ($empresa, $acao) {
            $empresa->refresh();
            $acao();
        });
    }
}
