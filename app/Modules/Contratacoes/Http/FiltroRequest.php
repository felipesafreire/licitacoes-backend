<?php

namespace App\Modules\Contratacoes\Http;

use App\Modules\Classificacoes\Domain\Categoria;
use App\Modules\Classificacoes\Domain\Exigencia;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class FiltroRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:200'],
            'categoria' => ['array'], 'categoria.*' => [Rule::enum(Categoria::class)],
            'uf' => ['array', 'max:27'], 'uf.*' => ['string', 'size:2'],
            'municipio' => ['array', 'max:100'], 'municipio.*' => ['integer'],
            'modalidade' => ['array'], 'modalidade.*' => ['integer', 'between:1,99'],
            'situacao' => ['array'], 'situacao.*' => ['integer', 'between:1,4'],
            'valor_min' => ['nullable', 'numeric', 'min:0'], 'valor_max' => ['nullable', 'numeric', 'min:0'],
            'prazo_ate' => ['nullable', 'date_format:Y-m-d'],
            'score_min' => ['nullable', 'integer', 'between:0,100'],
            'abertas' => ['boolean'], 'compativeis' => ['boolean'], 'favoritas' => ['boolean'],
            'interesse' => ['nullable', 'in:interessado,descartado'],
            'triagem' => ['nullable', 'in:descartadas'],
            'exige_atestado' => ['nullable', Rule::enum(Exigencia::class)],
            'exige_prova_conceito' => ['nullable', Rule::enum(Exigencia::class)],
            'exige_visita_presencial' => ['nullable', Rule::enum(Exigencia::class)],
            'ordenar' => ['nullable', 'in:score,prazo,valor,publicacao'],
            'direcao' => ['nullable', 'in:asc,desc'],
            'page' => ['integer', 'min:1'], 'per_page' => ['integer', 'between:1,100'],
        ];
    }
}
