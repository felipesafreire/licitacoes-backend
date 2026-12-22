<?php

namespace App\Modules\Alertas\Domain;

final readonly class Mensagem
{
    /** @param list<array{titulo: string, itens: list<array{titulo: string, detalhe: string, link: string}>}> $secoes */
    public function __construct(public string $assunto, public string $abertura, public array $secoes = []) {}

    public function html(): string
    {
        return view('emails.alerta', ['mensagem' => $this])->render();
    }
}
