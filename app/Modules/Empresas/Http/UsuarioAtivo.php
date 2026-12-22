<?php

namespace App\Modules\Empresas\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Desativar um usuário ou a empresa vale na hora, inclusive para quem já entrou. */
final class UsuarioAtivo
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user->ativo || ! $user->empresa->ativa) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
            }
            abort(401, 'Seu acesso foi desativado.');
        }

        return $next($request);
    }
}
