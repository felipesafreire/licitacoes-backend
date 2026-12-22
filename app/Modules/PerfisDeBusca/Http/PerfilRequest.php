<?php

namespace App\Modules\PerfisDeBusca\Http;

use App\Modules\Classificacoes\Domain\Categoria;
use App\Modules\PerfisDeBusca\Domain\CalculadoraDeScore;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PerfilRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $regras = [
            'brasil_todo' => ['required', 'boolean'],
            'municipios' => ['present', 'array', 'max:100'],
            'municipios.*' => ['integer', 'distinct', 'exists:municipios,codigo_ibge'],
            'raio_km' => ['required', 'integer', 'between:0,1000'],
            'valor_min' => ['nullable', 'numeric', 'min:0', 'max:1e12'],
            'valor_max' => ['nullable', 'numeric', 'min:0', 'max:1e12', ...($this->filled('valor_min') ? ['gte:valor_min'] : [])],
            'categorias' => ['required', 'array', 'min:1'],
            'categorias.*' => ['distinct', Rule::enum(Categoria::class)],
            'modalidades' => ['present', 'array'],
            'modalidades.*' => ['integer', 'distinct', 'between:1,99'],
            'score_minimo_alerta' => ['required', 'integer', 'between:0,100'],
            'pesos' => ['required', 'array:'.implode(',', array_keys(CalculadoraDeScore::PESOS_PADRAO))],
        ];
        foreach (['somente_abertas', 'ocultar_atestado', 'ocultar_prova_conceito', 'ocultar_presencial'] as $campo) {
            $regras[$campo] = ['required', 'boolean'];
        }
        foreach (array_keys(CalculadoraDeScore::PESOS_PADRAO) as $peso) {
            $regras["pesos.{$peso}"] = ['required', 'integer', 'between:0,100'];
        }

        return $regras;
    }
}
