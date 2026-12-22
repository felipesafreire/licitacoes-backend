<?php

namespace App\Modules\Assinaturas\Application;

use App\Modules\Assinaturas\Domain\Cobranca;
use App\Modules\Assinaturas\Domain\StatusPagamento;
use App\Modules\Assinaturas\Models\Pagamento;
use App\Modules\Empresas\Models\Empresa;
use App\Modules\PerfisDeBusca\Application\RecalcularScores;
use Illuminate\Support\Facades\DB;

/** Guarda o estado da cobrança e ajusta o prazo de acesso. Repetir a mesma informação não muda nada. */
final class RegistrarCobranca
{
    /** Folga para o boleto do mês seguinte compensar sem cortar o acesso. */
    private const int DIAS_DE_FOLGA = 5;

    public function executar(Cobranca $c): void
    {
        $voltou = DB::transaction(function () use ($c): bool {
            // A trava na empresa põe em fila avisos simultâneos da mesma cobrança.
            $empresa = Empresa::where('gateway_cliente', $c->cliente)->lockForUpdate()->first();
            if (! $empresa) {
                return false;
            }
            $pagamento = Pagamento::firstOrNew(['gateway_id' => $c->id]);
            $antes = $pagamento->exists ? $pagamento->status : null;
            if ($antes && ! $antes->podeVirar($c->status)) {
                return false;
            }
            $pagamento->fill(['empresa_id' => $empresa->id, 'status' => $c->status, 'valor' => $c->valor, 'vencimento' => $c->vencimento, 'url' => $c->url]);
            if ($c->status === StatusPagamento::Pago && ! ($pagamento->exists && $pagamento->pago_em)) {
                $pagamento->pago_em = today();
            }
            $pagamento->save();
            if ($antes === $c->status || $empresa->acesso_ate === null) {
                return false;
            }

            return $this->ajustarAcesso($empresa, $pagamento);
        });
        if ($voltou) {
            RecalcularScores::dispatch(); // Enquanto vencida, a empresa não recebeu notas.
        }
    }

    private function ajustarAcesso(Empresa $empresa, Pagamento $p): bool
    {
        $emDia = $empresa->acessoEmDia();
        if ($p->status === StatusPagamento::Pago) {
            $ate = $p->vencimento->max($p->pago_em)->copy()->addMonthNoOverflow()->addDays(self::DIAS_DE_FOLGA);
            $empresa->update(['acesso_ate' => $ate->max($empresa->acesso_ate)]);
        } elseif (in_array($p->status, [StatusPagamento::Estornado, StatusPagamento::Contestado], true)
            && ! Pagamento::where('empresa_id', $empresa->id)->where('status', StatusPagamento::Pago)->where('vencimento', '>', $p->vencimento)->exists()) {
            $empresa->update(['acesso_ate' => today()->subDay()->min($empresa->acesso_ate)]);
        }

        return ! $emDia && $empresa->acessoEmDia();
    }
}
