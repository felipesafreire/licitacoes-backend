<?php

use App\Modules\PerfisDeBusca\Application\RecalcularScores;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Schedule::command('radar:sincronizar publicacao')->twiceDaily(6, 12)->onOneServer();
Schedule::command('radar:sincronizar atualizacao')->everyTwoHours(15)->onOneServer();
Schedule::command('radar:sincronizar proposta')->dailyAt('03:00')->onOneServer();
Schedule::command('radar:sincronizar contrato --dias=3')->dailyAt('04:00')->onOneServer();
Schedule::command('radar:retomar')->hourlyAt(45)->onOneServer();
Schedule::command('radar:ler-editais')->hourlyAt(20)->onOneServer();
Schedule::command('radar:limpar-arquivos')->weeklyOn(0, '02:00')->onOneServer();
Schedule::command('radar:classificar-pendentes')->everyThirtyMinutes()->onOneServer();
Schedule::job(new RecalcularScores)->dailyAt('05:30')->onOneServer();
Schedule::command('radar:conferir-assinaturas')->dailyAt('06:30')->onOneServer();
Schedule::command('radar:lembretes')->dailyAt('07:00')->onOneServer();
Schedule::command('radar:resumo-diario')->dailyAt('07:30')->onOneServer();
Schedule::call(fn () => Cache::put('pulso:agendador', true, 180))->everyMinute();
