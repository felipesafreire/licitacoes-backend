<?php

namespace App\Providers;

use App\Modules\Assinaturas\Domain\GatewayDeCobranca;
use App\Modules\Assinaturas\Infrastructure\AsaasGateway;
use App\Modules\Classificacoes\Application\Triagem;
use App\Modules\Classificacoes\Domain\ClassificadorIA;
use App\Modules\Classificacoes\Infrastructure\AnthropicClassificador;
use App\Modules\Empresas\Http\AnotacaoPolicy;
use App\Modules\Empresas\Http\AtestadoPolicy;
use App\Modules\Empresas\Models\Anotacao;
use App\Modules\Empresas\Models\Atestado;
use App\Modules\Empresas\Models\User;
use App\Modules\Monitoramento\Domain\FontePncp;
use App\Modules\Monitoramento\Infrastructure\PncpHttpClient;
use App\Modules\PerfisDeBusca\Application\AvaliarContratacao;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        FontePncp::class => PncpHttpClient::class,
        GatewayDeCobranca::class => AsaasGateway::class,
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

        Gate::define('administrar', fn (User $user) => $user->admin);
        // Regras, IA e coleta valem para todas as empresas da instalação.
        Gate::define('operar', fn (User $user) => $user->operador);
        Gate::policy(Anotacao::class, AnotacaoPolicy::class);
        Gate::policy(Atestado::class, AtestadoPolicy::class);

        // O painel mostra se os workers estão vivos.
        Event::listen([Looping::class, JobProcessing::class], fn (Looping|JobProcessing $e) => Cache::put($e->connectionName === 'leitura' ? 'pulso:leitor' : 'pulso:worker', true, $e->connectionName === 'leitura' ? 1000 : 180));

        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(240)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by(mb_strtolower((string) $r->input('email')).'|'.$r->ip()),
            Limit::perMinute(30)->by($r->ip()),
        ]);
        // Cada pedido manda um e-mail: o limite por endereço impede usar o radar para importunar alguém.
        RateLimiter::for('cadastro', fn (Request $r) => [
            Limit::perMinute(5)->by('ip:'.$r->ip()),
            Limit::perHour(5)->by('email:'.mb_strtolower((string) $r->input('email'))),
        ]);
        RateLimiter::for('confirmacao', fn (Request $r) => Limit::perMinute(10)->by($r->ip()));
    }
}
