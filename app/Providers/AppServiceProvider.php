<?php

namespace App\Providers;

use App\Modules\Classificacoes\Application\Triagem;
use App\Modules\Classificacoes\Domain\ClassificadorIA;
use App\Modules\Classificacoes\Infrastructure\AnthropicClassificador;
use App\Modules\Monitoramento\Domain\FontePncp;
use App\Modules\Monitoramento\Infrastructure\PncpHttpClient;
use App\Modules\PerfisDeBusca\Application\AvaliarContratacao;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        FontePncp::class => PncpHttpClient::class,
        ClassificadorIA::class => AnthropicClassificador::class,
    ];

    public function register(): void
    {
        // Guardam regras e perfis em memória só durante um job ou requisição.
        $this->app->scoped(Triagem::class);
        $this->app->scoped(AvaliarContratacao::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(240)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by(mb_strtolower((string) $r->input('email')).'|'.$r->ip()),
            Limit::perMinute(30)->by($r->ip()),
        ]);
    }
}
