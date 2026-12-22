<?php

namespace App\Modules\Empresas\Http;

use App\Modules\Alertas\Application\Jobs\EnviarEmail;
use App\Modules\Alertas\Domain\Mensagem;
use App\Modules\Empresas\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

final class SenhaController
{
    /** A resposta é sempre a mesma, para não revelar quem tem conta. */
    public function esqueci(Request $request): JsonResponse
    {
        $dados = $request->validate(['email' => ['required', 'email', 'max:255']]);
        Password::sendResetLink($dados + ['ativo' => true], function (User $user, string $token): void {
            $link = rtrim((string) config('app.url'), '/').'/redefinir?'.http_build_query(['email' => $user->email, 'token' => $token]);
            EnviarEmail::dispatch($user->email, new Mensagem('Crie outra senha no Radar de Licitações', 'Recebemos um pedido para trocar sua senha. O link vale por 60 minutos. Se não foi você, ignore: a senha atual continua valendo.', [
                ['titulo' => 'Próximo passo', 'itens' => [['titulo' => 'Criar outra senha', 'detalhe' => '', 'link' => $link]]],
            ]));
        });

        return response()->json(['message' => 'Se este e-mail tiver conta, o link chega em instantes.'], 202);
    }

    public function redefinir(Request $request): Response
    {
        $dados = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:100'],
            'senha' => ['required', 'string', 'min:12', 'max:200'],
        ]);
        // A senha nova encerra as sessões abertas: o Sanctum compara a senha guardada em cada uma.
        $resultado = Password::reset(
            ['email' => $dados['email'], 'token' => $dados['token'], 'password' => $dados['senha'], 'ativo' => true],
            fn (User $user, string $senha) => $user->forceFill(['password' => $senha])->save(),
        );
        if ($resultado !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['token' => 'Este link venceu ou já foi usado. Peça outro.']);
        }

        return response()->noContent();
    }
}
