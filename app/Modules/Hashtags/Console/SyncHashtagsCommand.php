<?php

namespace App\Modules\Hashtags\Console;

use App\Modules\Hashtags\Models\Hashtag;
use App\Modules\Hashtags\Services\HashtagSyncService;
use App\Support\Meta\MetaApiException;
use Illuminate\Console\Command;

class SyncHashtagsCommand extends Command
{
    protected $signature = 'instagram:sync-hashtags {--hashtag= : nome de uma hashtag específica}';

    protected $description = 'Coleta os posts em destaque e recentes das hashtags acompanhadas';

    public function handle(HashtagSyncService $sync): int
    {
        $viewer = $sync->viewer();
        if (! $viewer) {
            $this->warn('Nenhuma conta ativa para fazer as consultas.');

            return self::SUCCESS;
        }

        $query = Hashtag::query()->orderBy('last_synced_at');
        if ($name = $this->option('hashtag')) {
            $query->where('name', Hashtag::normalize($name));
        }

        foreach ($query->get() as $hashtag) {
            try {
                $sync->sync($hashtag, $viewer);
            } catch (MetaApiException $e) {
                if ($e->isAuthError()) {
                    $viewer->markNeedsReconnect($e->getMessage());
                }
                $this->error('Coleta interrompida: '.$e->getMessage());

                return $e->isAuthError() ? self::FAILURE : self::SUCCESS;
            }
            $hashtag->refresh();
            $this->line('#'.$hashtag->name.': '.($hashtag->last_error ?? $hashtag->statusLabel()));
        }

        return self::SUCCESS;
    }
}
