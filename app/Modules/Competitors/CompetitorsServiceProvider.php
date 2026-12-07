<?php

namespace App\Modules\Competitors;

use App\Modules\Competitors\Console\SyncCompetitorsCommand;
use App\Support\Cron\CronRunner;
use App\Support\Cron\CronTask;
use Illuminate\Support\ServiceProvider;

/** Módulo Concorrentes: acompanha perfis públicos pela Business Discovery e compara com a sua conta. */
class CompetitorsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'competitors');
        $this->commands([SyncCompetitorsCommand::class]);

        // Uma vez por dia, a partir das 5h: seguidores do dia e números dos últimos 50 posts de cada perfil.
        $this->app->make(CronRunner::class)->register(
            new CronTask('concorrentes', 24 * 60, 'instagram:sync-competitors', notBeforeHour: 5),
        );
    }
}
