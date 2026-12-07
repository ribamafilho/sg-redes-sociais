<?php

namespace App\Modules\Hashtags;

use App\Modules\Hashtags\Console\SyncHashtagsCommand;
use App\Support\Cron\CronRunner;
use App\Support\Cron\CronTask;
use Illuminate\Support\ServiceProvider;

/** Módulo Hashtags: acompanha posts em destaque de hashtags do nicho pela busca oficial da Meta. */
class HashtagsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'hashtags');
        $this->commands([SyncHashtagsCommand::class]);

        // Uma vez por dia, a partir das 6h. Os "recentes" da Meta cobrem só as últimas 24h.
        $this->app->make(CronRunner::class)->register(
            new CronTask('hashtags', 24 * 60, 'instagram:sync-hashtags', notBeforeHour: 6),
        );
    }
}
