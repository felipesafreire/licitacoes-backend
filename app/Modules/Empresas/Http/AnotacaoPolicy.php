<?php

namespace App\Modules\Empresas\Http;

use App\Modules\Empresas\Models\Anotacao;
use App\Modules\Empresas\Models\User;
use Illuminate\Auth\Access\Response;

final class AnotacaoPolicy
{
    public function delete(User $user, Anotacao $anotacao): Response
    {
        if ($anotacao->empresa_id !== $user->empresa_id) {
            return Response::denyAsNotFound();
        }

        return $anotacao->user_id === $user->id || $user->admin ? Response::allow() : Response::deny('Só o autor ou um administrador pode apagar.');
    }
}
