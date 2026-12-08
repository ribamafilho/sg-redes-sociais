<?php

use App\Modules\Accounts\AccountsServiceProvider;
use App\Modules\Competitors\CompetitorsServiceProvider;
use App\Modules\Hashtags\HashtagsServiceProvider;
use App\Modules\Ideas\IdeasServiceProvider;
use App\Modules\Automations\AutomationsServiceProvider;
use App\Modules\System\SystemServiceProvider;
use App\Modules\Insights\InsightsServiceProvider;
use App\Modules\Publishing\PublishingServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,

    // Módulos do sistema. Para uma nova funcionalidade, crie app/Modules/<Nome>
    // com seu ServiceProvider e registre aqui.
    AccountsServiceProvider::class,
    InsightsServiceProvider::class,
    PublishingServiceProvider::class,
    CompetitorsServiceProvider::class,
    HashtagsServiceProvider::class,
    IdeasServiceProvider::class,
    AutomationsServiceProvider::class,
    SystemServiceProvider::class,
];
