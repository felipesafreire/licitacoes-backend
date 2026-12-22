<?php

namespace App\Modules\Alertas\Domain;

final readonly class Mensagem
{
    /** @param list<array{titulo: string, itens: list<array{titulo: string, detalhe: string, link: string}>}> $secoes */
    public function __construct(public string $assunto, public string $abertura, public array $secoes = []) {}

    public function texto(): string
    {
        $linhas = [$this->assunto, '', $this->abertura];
        foreach ($this->secoes as $secao) {
            array_push($linhas, '', mb_strtoupper($secao['titulo']));
            foreach ($secao['itens'] as $item) {
                array_push($linhas, "• {$item['titulo']}", "  {$item['detalhe']}", "  {$item['link']}");
            }
        }

        return implode("\n", $linhas);
    }

    public function html(): string
    {
        return view('emails.alerta', ['mensagem' => $this])->render();
    }
}
