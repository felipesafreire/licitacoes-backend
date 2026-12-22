<?php

namespace App\Modules\Empresas\Http;

use App\Modules\Empresas\Models\Atestado;
use App\Modules\Empresas\Models\User;
use Illuminate\Auth\Access\Response;

final class AtestadoPolicy
{
    public function alterar(User $user, Atestado $atestado): Response
    {
        return $atestado->empresa_id === $user->empresa_id ? Response::allow() : Response::denyAsNotFound();
    }
}
