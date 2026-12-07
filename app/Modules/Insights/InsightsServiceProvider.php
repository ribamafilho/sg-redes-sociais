<?php

namespace App\Modules\Insights;

use App\Modules\Insights\Console\SyncInsightsCommand;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/** Módulo Insights: coleta e painel de métricas da conta, posts, reels e stories. */
class InsightsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'insights');

        if ($this->app->runningInConsole()) {
            $this->commands([SyncInsightsCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            // De hora em hora: stories (somem em 24h) e posts da última semana.
            $schedule->command('instagram:sync-insights --account-days=1 --media-days=7')
                ->hourlyAt(7)->withoutOverlapping(30);

            // Uma vez por dia: métricas da conta dos últimos 3 dias (a Meta atrasa até 48h)
            // e posts dos últimos 90 dias.
            $schedule->command('instagram:sync-insights --account-days=3 --media-days=90')
                ->dailyAt('04:30')->withoutOverlapping(60);
        });
    }
}
