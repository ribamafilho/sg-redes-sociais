<?php

namespace App\Providers;

use App\Support\Cron\CronRunner;
use App\Support\Meta\GraphClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(GraphClient::class, fn () => GraphClient::fromConfig());
        $this->app->singleton(CronRunner::class);
    }

    public function boot(): void
    {
        //
    }
}
