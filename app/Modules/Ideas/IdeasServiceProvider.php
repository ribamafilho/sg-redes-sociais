<?php

namespace App\Modules\Ideas;

use App\Modules\Ideas\Console\GenerateIdeasCommand;
use App\Support\Cron\CronRunner;
use App\Support\Cron\CronTask;
use Illuminate\Support\ServiceProvider;

/** Módulo Ideias: sugestões de conteúdo com roteiro, geradas por IA a partir do que engaja no nicho. */
class IdeasServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'ideas');
        $this->commands([GenerateIdeasCommand::class]);

        $cron = $this->app->make(CronRunner::class);
        // A cada chamada: conclui gerações pedidas que a hospedagem tenha interrompido.
        $cron->register(new CronTask('ideias', 1, 'ideas:generate'));
        // Toda semana, a partir das 7h: um lote automático, se estiver ligado no perfil.
        $cron->register(new CronTask('ideias-semanais', 24 * 60, 'ideas:generate', ['--auto' => true], notBeforeHour: 7));
    }
}
