<?php

namespace App\Modules\Empresas\Http;

use App\Modules\Empresas\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
final class UsuarioResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->name,
            'email' => $this->email,
            'admin' => (bool) $this->admin,
            'operador' => (bool) $this->operador,
            'empresa' => ['id' => $this->empresa->id, 'nome' => $this->empresa->nome, 'acesso_ate' => $this->empresa->acesso_ate?->toDateString()],
        ];
    }
}
