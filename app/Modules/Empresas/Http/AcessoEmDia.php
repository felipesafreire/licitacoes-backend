<?php

namespace App\Modules\Empresas\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Com o teste ou a assinatura vencidos, só a conta e a assinatura respondem. Nada é apagado. */
final class AcessoEmDia
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user->operador || $user->empresa->acessoEmDia(), 402, 'O acesso da sua empresa venceu. Veja a assinatura em Ajustes.');

        return $next($request);
    }
}
