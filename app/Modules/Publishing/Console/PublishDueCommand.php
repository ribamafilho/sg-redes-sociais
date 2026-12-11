<?php

namespace App\Modules\Publishing\Console;

use App\Modules\Publishing\Services\MediaStorage;
use App\Modules\Publishing\Services\PublishingService;
use Illuminate\Console\Command;

class PublishDueCommand extends Command
{
    protected $signature = 'instagram:publish-due {--cleanup : Só apaga mídias antigas de publicações concluídas}';

    protected $description = 'Envia à Meta as publicações agendadas que estão na hora';

    public function handle(PublishingService $service, MediaStorage $storage): int
    {
        if ($this->option('cleanup')) {
            $this->info($service->cleanupMedia($storage).' arquivo(s) de mídia apagado(s).');
            app(\App\Modules\Publishing\Services\ChunkedUploads::class)->cleanup();

            return self::SUCCESS;
        }

        $result = $service->processDue();
        $this->info("Publicadas: {$result['published']}. Com falha: {$result['failed']}.");

        return self::SUCCESS;
    }
}
