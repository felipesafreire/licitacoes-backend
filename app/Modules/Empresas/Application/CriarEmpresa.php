<?php

namespace App\Modules\Empresas\Application;

use App\Modules\Alertas\Models\ConfiguracaoNotificacao;
use App\Modules\Empresas\Models\Empresa;
use App\Modules\Empresas\Models\User;
use App\Modules\PerfisDeBusca\Application\RecalcularScores;
use App\Modules\PerfisDeBusca\Models\PerfilBusca;
use Illuminate\Support\Facades\DB;

/** Empresa pronta para uso: perfil de busca, alertas e primeiro administrador. */
final class CriarEmpresa
{
    /** @param array{nome: string, email: string, senha: string, termos_aceitos_em?: string} $admin a senha pode já vir com hash */
    public function executar(Empresa $empresa, array $admin, bool $operador = false): Empresa
    {
        DB::transaction(function () use ($empresa, $admin, $operador) {
            $empresa->save();
            PerfilBusca::daEmpresa($empresa->id);
            ConfiguracaoNotificacao::daEmpresa($empresa->id);
            (new User)->forceFill([
                'empresa_id' => $empresa->id,
                'name' => $admin['nome'],
                'email' => $admin['email'],
                'password' => $admin['senha'],
                'admin' => true,
                'operador' => $operador,
                'termos_aceitos_em' => $admin['termos_aceitos_em'] ?? null,
            ])->save();
        });
        RecalcularScores::dispatch();

        return $empresa;
    }
}
