<?php

namespace App\Modules\Empresas\Console;

use App\Modules\Empresas\Models\Empresa;
use App\Modules\Empresas\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class CriarAdmin extends Command
{
    protected $signature = 'radar:criar-admin {email} {--nome=Administrador} {--empresa=Minha empresa}';

    protected $description = 'Cria a empresa e o usuário administrador';

    public function handle(): int
    {
        $dados = ['email' => $this->argument('email'), 'senha' => $this->secret('Senha (mínimo 12 caracteres)')];
        $validacao = Validator::make($dados, ['email' => 'required|email|unique:users', 'senha' => 'required|string|min:12']);
        if ($validacao->fails()) {
            $this->error(implode(PHP_EOL, $validacao->errors()->all()));

            return self::FAILURE;
        }

        DB::transaction(function () use ($dados) {
            $empresa = Empresa::firstOrCreate(['nome' => $this->option('empresa')]);
            (new User)->forceFill([
                'empresa_id' => $empresa->id,
                'name' => $this->option('nome'),
                'email' => $dados['email'],
                'password' => $dados['senha'],
                'admin' => true,
            ])->save();
        });
        $this->info('Administrador criado.');

        return self::SUCCESS;
    }
}
