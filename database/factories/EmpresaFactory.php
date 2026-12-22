<?php

namespace Database\Factories;

use App\Modules\Empresas\Models\Empresa;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Empresa> */
class EmpresaFactory extends Factory
{
    protected $model = Empresa::class;

    public function definition(): array
    {
        return ['nome' => fake()->company()];
    }
}
