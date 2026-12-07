<?php

namespace App\Providers;

use App\Support\Meta\GraphClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(GraphClient::class, fn () => GraphClient::fromConfig());
    }

    public function boot(): void
    {
        //
    }
}
