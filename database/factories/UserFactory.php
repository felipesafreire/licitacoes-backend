<?php

namespace Database\Factories;

use App\Modules\Empresas\Models\Empresa;
use App\Modules\Empresas\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'senha-de-teste-1',
        ];
    }

    public function operador(): static
    {
        return $this->afterMaking(fn (User $u) => $u->forceFill(['admin' => true, 'operador' => true]));
    }

    public function admin(): static
    {
        return $this->afterMaking(fn (User $u) => $u->forceFill(['admin' => true]));
    }
}
