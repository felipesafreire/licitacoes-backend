<?php

namespace App\Modules\Empresas\Console;

use App\Modules\Empresas\Application\CriarEmpresa;
use App\Modules\Empresas\Models\Empresa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

final class CriarAdmin extends Command
{
    protected $signature = 'radar:criar-admin {email} {--nome=Administrador} {--empresa=Minha empresa}';

    protected $description = 'Cria a empresa e um administrador que também opera a instalação';

    public function handle(CriarEmpresa $criar): int
    {
        $dados = ['email' => $this->argument('email'), 'senha' => $this->secret('Senha (mínimo 12 caracteres)')];
        $validacao = Validator::make($dados, ['email' => 'required|email|unique:users', 'senha' => 'required|string|min:12']);
        if ($validacao->fails()) {
            $this->error(implode(PHP_EOL, $validacao->errors()->all()));

            return self::FAILURE;
        }

        $criar->executar(
            Empresa::firstOrNew(['nome' => $this->option('empresa')]),
            ['nome' => $this->option('nome'), 'email' => $dados['email'], 'senha' => $dados['senha']],
            operador: true,
        );
        $this->info('Administrador criado.');

        return self::SUCCESS;
    }
}
