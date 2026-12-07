<?php

namespace App\Modules\Accounts;

use Illuminate\Support\ServiceProvider;

/** Módulo Contas: conexão das contas do Instagram via Facebook Login for Business. */
class AccountsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'accounts');
    }
}
