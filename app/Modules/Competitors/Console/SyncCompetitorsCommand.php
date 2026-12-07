<?php

namespace App\Modules\Competitors\Console;

use App\Modules\Competitors\Models\Competitor;
use App\Modules\Competitors\Services\CompetitorSyncService;
use App\Support\Meta\MetaApiException;
use Illuminate\Console\Command;

class SyncCompetitorsCommand extends Command
{
    protected $signature = 'instagram:sync-competitors
        {--competitor= : ID interno ou @usuario de um perfil específico}
        {--pages=1 : Páginas de 50 posts a buscar por perfil}';

    protected $description = 'Coleta dados públicos dos perfis concorrentes (Business Discovery)';

    public function handle(CompetitorSyncService $sync): int
    {
        $viewer = $sync->viewer();
        if (! $viewer) {
            $this->warn('Nenhuma conta ativa para fazer as consultas.');

            return self::SUCCESS;
        }
        $sync->ensureOwnProfiles();

        $query = Competitor::query()->orderBy('last_synced_at');
        if ($ref = $this->option('competitor')) {
            $query->where(fn ($q) => $q->where('id', $ref)->orWhere('username', ltrim(strtolower($ref), '@')));
        }

        foreach ($query->get() as $competitor) {
            // Perfis novos buscam mais histórico para já ter o que comparar.
            $pages = $competitor->last_synced_at ? (int) $this->option('pages') : max(4, (int) $this->option('pages'));
            try {
                $sync->sync($competitor, $viewer, $pages);
            } catch (MetaApiException $e) {
                if ($e->isAuthError()) {
                    $viewer->markNeedsReconnect($e->getMessage());
                }
                $this->error('Coleta interrompida: '.$e->getMessage());

                return $e->isAuthError() ? self::FAILURE : self::SUCCESS;
            }
            $competitor->refresh();
            $this->line(sprintf('@%s: %s', $competitor->username, $competitor->last_error ?? $competitor->statusLabel()));
        }

        return self::SUCCESS;
    }
}
