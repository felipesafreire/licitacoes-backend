<?php

namespace App\Modules\Alertas\Application;

use App\Modules\Alertas\Application\Jobs\EnviarAlerta;
use App\Modules\Alertas\Models\AlertaEnviado;
use App\Modules\Alertas\Models\ConfiguracaoNotificacao;
use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\PerfisDeBusca\Models\Avaliacao;
use App\Modules\PerfisDeBusca\Models\PerfilBusca;

final class AlertarOportunidade
{
    /** Evita uma enxurrada na carga inicial; as mais antigas aparecem no painel e no resumo. */
    private const int DIAS_RECENTES = 2;

    public function __construct(private readonly Canais $canais) {}

    public function executar(PerfilBusca $perfil, Contratacao $c, Avaliacao $avaliacao): void
    {
        if (! $avaliacao->compativel || $avaliacao->score < $perfil->score_minimo_alerta || ! $c->estaAberta()
            || ! $c->data_publicacao?->gte(now()->subDays(self::DIAS_RECENTES))) {
            return;
        }
        $config = ConfiguracaoNotificacao::daEmpresa($perfil->empresa_id);
        if (! $config->alerta_imediato) {
            return;
        }
        $chave = "oportunidade:{$c->id}";
        $enviados = AlertaEnviado::where('empresa_id', $perfil->empresa_id)->where('chave', $chave)->where('status', 'enviado')->pluck('canal')->all();
        foreach (array_diff($this->canais->ativos($config), $enviados) as $canal) {
            EnviarAlerta::dispatch($perfil->empresa_id, $canal, $chave, $c->id)->onQueue('alertas');
        }
    }
}
