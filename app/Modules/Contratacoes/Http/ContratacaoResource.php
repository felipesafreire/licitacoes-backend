<?php

namespace App\Modules\Contratacoes\Http;

use App\Modules\Classificacoes\Domain\Exigencia;
use App\Modules\Contratacoes\Models\Contratacao;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Contratacao */
class ContratacaoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $exigencia = fn (string $campo): string => $this->resource->getAttribute($campo) ?? Exigencia::NaoIdentificado->value;
        $score = $this->resource->getAttribute('score');

        return [
            'id' => $this->id,
            'numero_controle_pncp' => $this->numero_controle_pncp,
            'objeto' => $this->objeto,
            'resumo' => $this->resource->getAttribute('resumo'),
            'orgao' => $this->orgao->razao_social,
            'municipio' => $this->municipio_nome,
            'uf' => $this->uf,
            'modalidade' => $this->modalidade_nome,
            'situacao' => $this->situacao_nome,
            'aberta' => $this->estaAberta(),
            'valor_estimado' => $this->valor_estimado ?: null,
            'data_publicacao' => $this->data_publicacao?->toIso8601String(),
            'data_encerramento' => $this->data_encerramento?->toIso8601String(),
            'categoria' => $this->resource->getAttribute('categoria'),
            'classificada_por_ia' => (bool) $this->resource->getAttribute('classificada_por_ia'),
            'score' => $score === null ? null : (int) $score,
            'compativel' => (bool) $this->resource->getAttribute('compativel'),
            'exigencias' => [
                'atestado' => $exigencia('exige_atestado'),
                'prova_conceito' => $exigencia('exige_prova_conceito'),
                'visita_presencial' => $exigencia('exige_visita_presencial'),
            ],
            'interesse' => $this->resource->getAttribute('interesse'),
            'favorito' => (bool) $this->resource->getAttribute('favorito'),
        ];
    }
}
