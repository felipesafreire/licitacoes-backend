<?php

namespace App\Modules\Empresas\Http;

use App\Modules\Alertas\Application\Jobs\EnviarEmail;
use App\Modules\Alertas\Domain\Mensagem;
use App\Modules\Alertas\Models\ConfiguracaoNotificacao;
use App\Modules\Assinaturas\Models\ConfiguracaoComercial;
use App\Modules\Assinaturas\Models\Plano;
use App\Modules\Empresas\Application\CriarEmpresa;
use App\Modules\Empresas\Models\Empresa;
use App\Modules\Empresas\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Cadastro público. A empresa só é criada quando o e-mail é confirmado; até lá o pedido fica no cache. */
final class CadastroController
{
    private const int HORAS_DO_LINK = 24;

    public function show(): JsonResponse
    {
        $config = ConfiguracaoComercial::atual();

        return response()->json(['data' => [
            'aberto' => $config->cadastro_aberto,
            'dias_teste' => $config->dias_teste,
            'url_termos' => $config->url_termos,
            'planos' => $config->cadastro_aberto ? Plano::where('ativo', true)->orderBy('preco')->get(['id', 'nome', 'preco', 'limite_usuarios']) : [],
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(ConfiguracaoComercial::atual()->cadastro_aberto, 403, 'O cadastro está fechado.');
        $dados = $request->validate([
            'empresa' => ['required', 'string', 'max:200'],
            'nome' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'senha' => ['required', 'string', 'min:12', 'max:200'],
            'aceite' => ['accepted'],
        ]);
        // Antes da consulta: o tempo da resposta não pode revelar se o e-mail existe.
        $senha = Hash::make($dados['senha']);

        if (User::where('email', $dados['email'])->exists()) {
            $mensagem = $this->mensagem('Você já tem conta no Radar de Licitações', 'Alguém pediu um cadastro com este e-mail, que já tem conta. Se foi você e a senha se perdeu, crie outra. Se não foi, ignore.', 'Criar outra senha', 'esqueci');
        } else {
            $token = Str::random(64);
            Cache::put($this->chave($token), ['nome' => $dados['nome'], 'email' => $dados['email'], 'senha' => $senha, 'empresa' => $dados['empresa'], 'termos_aceitos_em' => now()->toIso8601String()], now()->addHours(self::HORAS_DO_LINK));
            $mensagem = $this->mensagem('Confirme seu cadastro no Radar de Licitações', 'Falta um passo para criar sua conta. O link vale por '.self::HORAS_DO_LINK.' horas. Se não foi você quem pediu, ignore este e-mail.', 'Confirmar cadastro', 'confirmar?token='.$token);
        }
        EnviarEmail::dispatch($dados['email'], $mensagem);

        return response()->json(['message' => 'Enviamos um e-mail com o próximo passo.'], 202);
    }

    public function confirmar(Request $request, CriarEmpresa $criar): JsonResponse
    {
        $chave = $this->chave($request->validate(['token' => ['required', 'string', 'max:100']])['token']);
        $pedido = Cache::get($chave);
        abort_unless($pedido && ConfiguracaoComercial::atual()->cadastro_aberto, 410, 'Este link venceu ou já foi usado. Se já confirmou, é só entrar.');

        try {
            $empresa = $criar->executar(new Empresa(['nome' => $pedido['empresa'], 'acesso_ate' => today()->addDays(ConfiguracaoComercial::atual()->dias_teste)]), $pedido);
        } catch (UniqueConstraintViolationException) {
            abort(410, 'Este link venceu ou já foi usado. Se já confirmou, é só entrar.');
        }
        Cache::forget($chave); // Só depois de criar: uma falha passageira não pode queimar o link.
        ConfiguracaoNotificacao::daEmpresa($empresa->id)->update(['email_ativo' => true, 'emails' => [$pedido['email']]]);

        return response()->json(['message' => 'Conta criada.'], 201);
    }

    private function chave(string $token): string
    {
        return 'cadastro:'.hash('sha256', $token);
    }

    private function mensagem(string $assunto, string $abertura, string $acao, string $caminho): Mensagem
    {
        return new Mensagem($assunto, $abertura, [['titulo' => 'Próximo passo', 'itens' => [['titulo' => $acao, 'detalhe' => '', 'link' => rtrim((string) config('app.url'), '/')."/{$caminho}"]]]]);
    }
}
