<?php

namespace App\Modules\Alertas\Application\Jobs;

use App\Modules\Alertas\Application\Canais;
use App\Modules\Alertas\Application\Mensagens;
use App\Modules\Alertas\Domain\FalhaNoEnvio;
use App\Modules\Alertas\Models\AlertaEnviado;
use App\Modules\Alertas\Models\ConfiguracaoNotificacao;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;

/** Envia por um canal. A linha única em alertas_enviados reserva o envio e impede repetição. */
final class EnviarAlerta implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    public function __construct(
        public readonly int $empresaId,
        public readonly string $canal,
        public readonly string $chave,
        public readonly ?int $contratacaoId = null,
    ) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(Canais $canais, Mensagens $mensagens): void
    {
        $config = ConfiguracaoNotificacao::daEmpresa($this->empresaId);
        $canal = $canais->obter($this->canal);
        if (! $canal->ativo($config) || ! $this->reservar()) {
            return;
        }

        try {
            $mensagem = $this->contratacaoId ? $mensagens->oportunidade($this->contratacaoId, $this->empresaId) : $mensagens->resumo($this->empresaId);
            if (! $mensagem) {
                $this->linha()->delete();

                return;
            }
            $canal->enviar($config, $mensagem);
        } catch (FalhaNoEnvio $e) {
            $this->linha()->update(['status' => 'falhou', 'erro' => $e->getMessage()]);
            throw $e;
        }
        $this->linha()->update(['status' => 'enviado', 'erro' => null, 'enviado_em' => now()]);
    }

    private function reservar(): bool
    {
        $agora = now();
        $criada = AlertaEnviado::insertOrIgnore([
            'empresa_id' => $this->empresaId, 'canal' => $this->canal, 'chave' => $this->chave,
            'contratacao_id' => $this->contratacaoId, 'tipo' => $this->contratacaoId ? 'oportunidade' : 'resumo',
            'status' => 'enviando', 'created_at' => $agora, 'updated_at' => $agora,
        ]);

        // Reassume falhas e reservas abandonadas por um worker que caiu.
        return $criada === 1 || $this->linha()->where(fn ($q) => $q->where('status', 'falhou')
            ->orWhere(fn ($q) => $q->where('status', 'enviando')->where('updated_at', '<', now()->subMinutes(10))))
            ->update(['status' => 'enviando']) === 1;
    }

    /** @return Builder<AlertaEnviado> */
    private function linha(): Builder
    {
        return AlertaEnviado::where(['empresa_id' => $this->empresaId, 'canal' => $this->canal, 'chave' => $this->chave]);
    }
}
