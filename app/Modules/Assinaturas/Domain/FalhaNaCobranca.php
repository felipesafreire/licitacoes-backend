<?php

namespace App\Modules\Assinaturas\Domain;

use Illuminate\Http\JsonResponse;
use RuntimeException;

final class FalhaNaCobranca extends RuntimeException
{
    /** @param bool $recusada true quando o gateway respondeu e não aceitou os dados */
    public function __construct(string $mensagem, private readonly bool $recusada = false)
    {
        parent::__construct($mensagem);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], $this->recusada ? 422 : 502);
    }
}
