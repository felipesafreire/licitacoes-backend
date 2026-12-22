<?php

namespace App\Modules\Empresas\Http;

use App\Modules\Empresas\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

final class AutenticacaoController
{
    public function login(LoginRequest $request): UsuarioResource
    {
        if (! Auth::guard('web')->attemptWhen($request->validated(), fn (User $u) => $u->ativo && $u->empresa->ativa)) {
            throw ValidationException::withMessages(['email' => 'E-mail ou senha inválidos.']);
        }
        $request->session()->regenerate();

        return new UsuarioResource($request->user('web'));
    }

    public function me(Request $request): UsuarioResource
    {
        return new UsuarioResource($request->user());
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
