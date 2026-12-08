<?php

namespace App\Modules\System;

use App\Modules\System\Console\BackupCommand;
use App\Modules\System\Console\HealthCheckCommand;
use App\Modules\System\Models\SystemAlert;
use App\Support\Cron\CronRunner;
use App\Support\Cron\CronTask;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Throwable;

/** Módulo Sistema: alertas, histórico de ações, verificação de saúde e backup. */
class SystemServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'system');
        $this->commands([BackupCommand::class, HealthCheckCommand::class]);

        $cron = $this->app->make(CronRunner::class);
        $cron->register(new CronTask('saude', 30, 'app:health'));
        $cron->register(new CronTask('backup', 24 * 60, 'app:backup', notBeforeHour: 2));

        // Faixa de aviso no topo de todas as páginas: alertas abertos e cron parado.
        View::composer('layouts.app', function ($view) use ($cron) {
            try {
                $beat = $cron->heartbeat();
                $view->with('systemBanner', [
                    'alerts' => SystemAlert::open()->count(),
                    'critical' => SystemAlert::open()->where('level', 'critical')->count(),
                    'cronStale' => $beat === null ? null : ($beat->lt(now()->subMinutes(20)) ? $beat : false),
                ]);
            } catch (Throwable) {
                $view->with('systemBanner', null);
            }
        });
    }
}
