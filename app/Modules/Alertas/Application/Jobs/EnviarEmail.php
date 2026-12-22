<?php

namespace App\Modules\Alertas\Application\Jobs;

use App\Modules\Alertas\Domain\Mensagem;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/** E-mail avulso para uma pessoa. Criptografado na fila porque pode levar um link que dá acesso à conta. */
final class EnviarEmail implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    public function __construct(public readonly string $para, public readonly Mensagem $mensagem)
    {
        $this->onQueue('alertas');
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(): void
    {
        Mail::html($this->mensagem->html(), fn ($m) => $m->to($this->para)->subject($this->mensagem->assunto));
    }
}
