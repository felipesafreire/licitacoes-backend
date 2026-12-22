<?php

namespace App\Modules\Empresas\Http;

use App\Modules\Empresas\Models\Empresa;
use App\Modules\Empresas\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class UsuarioController
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => User::where('empresa_id', $request->user()->empresa_id)->orderBy('name')->get()->map($this->formatar(...))]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = (new User)->forceFill($this->validar($request) + ['empresa_id' => $request->user()->empresa_id]);
        $this->salvarNoLimite($user);

        return response()->json(['data' => $this->formatar($user->refresh())], 201);
    }

    public function update(Request $request, User $usuario): JsonResponse
    {
        abort_unless($usuario->empresa_id === $request->user()->empresa_id, 404);
        $dados = $this->validar($request, $usuario);
        if ($usuario->is($request->user()) && ! ($dados['admin'] && $dados['ativo'])) {
            // Sem isto a empresa poderia ficar sem nenhum administrador.
            throw ValidationException::withMessages(['admin' => 'Você não pode desativar nem rebaixar o próprio acesso.']);
        }
        $this->salvarNoLimite($usuario->forceFill($dados));

        return response()->json(['data' => $this->formatar($usuario)]);
    }

    public function trocarSenha(Request $request): Response
    {
        $dados = $request->validate([
            'senha_atual' => ['required', 'string', 'max:200'],
            'senha' => ['required', 'string', 'min:12', 'max:200', 'different:senha_atual'],
        ]);
        if (! Hash::check($dados['senha_atual'], $request->user()->password)) {
            throw ValidationException::withMessages(['senha_atual' => 'Senha atual incorreta.']);
        }
        $request->user()->forceFill(['password' => $dados['senha']])->save();
        // Mantém esta sessão; o Sanctum encerra as outras porque a senha guardada nelas mudou.
        Auth::guard('web')->login($request->user());
        $request->session()->regenerate();

        return response()->noContent();
    }

    /** Quem não ocupa uma vaga nova é salvo mesmo se o plano já estiver cheio. */
    private function salvarNoLimite(User $user): void
    {
        DB::transaction(function () use ($user) {
            if ($user->ativo && (! $user->exists || $user->isDirty('ativo'))) {
                $limite = Empresa::with('plano')->lockForUpdate()->findOrFail($user->empresa_id)->plano?->limite_usuarios;
                if ($limite && User::where('empresa_id', $user->empresa_id)->where('ativo', true)->count() >= $limite) {
                    throw ValidationException::withMessages(['ativo' => "Seu plano aceita até {$limite} pessoas com acesso."]);
                }
            }
            $user->save();
        });
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, ?User $usuario = null): array
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($usuario)],
            'senha' => [$usuario ? 'nullable' : 'required', 'string', 'min:12', 'max:200'],
            'admin' => ['required', 'boolean'],
            'ativo' => ['required', 'boolean'],
        ]);

        return ['name' => $dados['nome'], 'email' => $dados['email'], 'admin' => $dados['admin'], 'ativo' => $dados['ativo']]
            + (filled($dados['senha'] ?? null) ? ['password' => $dados['senha']] : []);
    }

    /** @return array{id: int, nome: string, email: string, admin: bool, ativo: bool} */
    private function formatar(User $u): array
    {
        return ['id' => $u->id, 'nome' => $u->name, 'email' => $u->email, 'admin' => $u->admin, 'ativo' => $u->ativo];
    }
}
