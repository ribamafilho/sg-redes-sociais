<?php

namespace App\Modules\Insights;

use App\Modules\Insights\Console\SyncInsightsCommand;
use App\Support\Cron\CronRunner;
use App\Support\Cron\CronTask;
use Illuminate\Support\ServiceProvider;

/** Módulo Insights: coleta e painel de métricas da conta, posts, reels e stories. */
class InsightsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'insights');

        // Registrado também fora do console, porque o cron por URL chama o comando via Artisan::call.
        $this->commands([SyncInsightsCommand::class]);

        $cron = $this->app->make(CronRunner::class);

        // De hora em hora: stories (somem em 24h) e posts da última semana.
        $cron->register(new CronTask('insights-hora', 60, 'instagram:sync-insights', [
            '--account-days' => 1, '--media-days' => 7,
        ]));

        // Uma vez por dia, a partir das 4h: métricas da conta dos últimos 3 dias
        // (a Meta atrasa até 48h) e posts dos últimos 90 dias.
        $cron->register(new CronTask('insights-dia', 24 * 60, 'instagram:sync-insights', [
            '--account-days' => 3, '--media-days' => 90,
        ], notBeforeHour: 4));
    }
}
