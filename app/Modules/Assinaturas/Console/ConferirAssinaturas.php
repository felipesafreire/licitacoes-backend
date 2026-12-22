<?php

namespace App\Modules\Assinaturas\Console;

use App\Modules\Alertas\Application\Jobs\EnviarEmail;
use App\Modules\Alertas\Domain\Mensagem;
use App\Modules\Assinaturas\Application\GerirAssinatura;
use App\Modules\Assinaturas\Domain\FalhaNaCobranca;
use App\Modules\Assinaturas\Domain\GatewayDeCobranca;
use App\Modules\Empresas\Models\Empresa;
use Illuminate\Console\Command;

final class ConferirAssinaturas extends Command
{
    protected $signature = 'radar:conferir-assinaturas';

    protected $description = 'Busca cobranças cujo aviso se perdeu e avisa as empresas cujo acesso termina em três dias';

    public function handle(GatewayDeCobranca $gateway, GerirAssinatura $gerir): int
    {
        $falhas = 0;
        if ($gateway->disponivel()) {
            Empresa::whereNotNull('gateway_assinatura')->eachById(function (Empresa $e) use ($gerir, &$falhas) {
                try {
                    $gerir->conferir($e);
                } catch (FalhaNaCobranca $erro) {
                    report($erro);
                    $falhas++;
                }
            });
        }
        Empresa::where('ativa', true)->whereDate('acesso_ate', today()->addDays(3))->eachById(function (Empresa $e) {
            $mensagem = new Mensagem('Seu acesso ao Radar de Licitações termina em 3 dias', "O acesso da empresa {$e->nome} vai até {$e->acesso_ate?->format('d/m/Y')}. Depois disso os alertas param, mas nada é apagado.", [
                ['titulo' => 'Para continuar', 'itens' => [['titulo' => 'Ver a assinatura', 'detalhe' => 'Escolha um plano ou pague a cobrança em aberto.', 'link' => rtrim((string) config('app.url'), '/').'/configuracoes?aba=assinatura']]],
            ]);
            $e->usuarios()->where('admin', true)->where('ativo', true)->pluck('email')->each(fn (string $email) => EnviarEmail::dispatch($email, $mensagem));
        });

        return $falhas === 0 ? self::SUCCESS : self::FAILURE;
    }
}
