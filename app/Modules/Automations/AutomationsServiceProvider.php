<?php

namespace App\Modules\Automations;

use App\Modules\Automations\Console\RunAutomationsCommand;
use App\Support\Cron\CronRunner;
use App\Support\Cron\CronTask;
use Illuminate\Support\ServiceProvider;

/** Módulo Automações: respostas em comentários e fluxos no Direct, com ritmo humano e limites. */
class AutomationsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'automations');
        $this->commands([RunAutomationsCommand::class]);

        // A cada chamada do cron. Os atrasos aleatórios ficam por conta da fila, não do cron.
        $this->app->make(CronRunner::class)->register(new CronTask('automacoes', 1, 'automations:run'));
    }
}
