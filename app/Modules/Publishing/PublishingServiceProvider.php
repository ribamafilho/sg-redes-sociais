<?php

namespace App\Modules\Publishing;

use App\Modules\Publishing\Console\PublishDueCommand;
use App\Modules\Publishing\Services\MediaStorage;
use App\Support\Cron\CronRunner;
use App\Support\Cron\CronTask;
use Illuminate\Support\ServiceProvider;

/** Módulo Publicações: posts, carrosséis, reels e stories, com agendamento e menções. */
class PublishingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MediaStorage::class, fn () => MediaStorage::fromConfig());
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'publishing');
        $this->commands([PublishDueCommand::class]);

        $cron = $this->app->make(CronRunner::class);
        // A cada chamada do cron: envia o que está na hora.
        $cron->register(new CronTask('publicacoes', 1, 'instagram:publish-due'));
        // Uma vez por dia: apaga do servidor mídias de publicações antigas.
        $cron->register(new CronTask('publicacoes-limpeza', 24 * 60, 'instagram:publish-due', ['--cleanup' => true], notBeforeHour: 3));
    }
}
